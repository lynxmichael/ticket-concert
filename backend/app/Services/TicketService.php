<?php

namespace App\Services;

use App\Jobs\GenerateOrderTickets;
use App\Mail\TicketMail;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Throwable;

/**
 * Le service est découpé en DEUX temps :
 *
 *  1. createMissingTicketRows() — quelques millisecondes. Crée uniquement les
 *     lignes `tickets` (code + statut). Seule partie autorisée à vivre dans la
 *     transaction de confirmation de paiement.
 *
 *  2. ensureAssets() — plusieurs secondes par billet (QR + rendu dompdf). Jamais
 *     dans une transaction : un job de file d'attente s'en charge, ou bien c'est
 *     fait à la volée au moment du téléchargement.
 */
class TicketService
{
    protected string $defaultColor = '#F5573B';

    /** Largeur utile d'une page A4 à 96 dpi, en pixels. */
    protected const SHEET_WIDTH = 794;

    /*
    |--------------------------------------------------------------------------
    | Cycle de vie des billets
    |--------------------------------------------------------------------------
    */

    /**
     * Crée les lignes de billets manquantes pour une commande. Idempotent.
     *
     * @return int Nombre de billets créés
     */
    public function createMissingTicketRows(Order $order): int
    {
        $missing = max(0, $order->quantity - $order->tickets()->count());

        for ($i = 0; $i < $missing; $i++) {
            Ticket::create([
                'order_id' => $order->id,
                'ticket_type_id' => $order->ticket_type_id,
                'code' => $this->generateUniqueCode(),
                'status' => 'valid',
            ]);
        }

        return $missing;
    }

    /**
     * Génère le QR et le PDF d'un billet s'ils n'existent pas encore (en base ET
     * sur le disque). Coûteux : à n'appeler que hors transaction.
     */
    public function ensureAssets(Ticket $ticket): Ticket
    {
        if (! $ticket->qr_path || ! Storage::disk('public')->exists($ticket->qr_path)) {
            $this->generateQrCode($ticket);
        }

        if (! $ticket->pdf_path || ! Storage::disk('public')->exists($ticket->pdf_path)) {
            $this->generatePdf($ticket);
        }

        return $ticket;
    }

    public function buildAssetsForOrder(Order $order): void
    {
        $order->load('tickets');

        foreach ($order->tickets as $ticket) {
            try {
                $this->ensureAssets($ticket);
            } catch (Throwable $e) {
                Log::error("Fabrication du billet {$ticket->code} impossible", [
                    'order' => $order->order_ref,
                    'exception' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Chaîne complète et synchrone. Réservée aux commandes artisan et au job.
     * À ne PLUS appeler depuis un contrôleur.
     */
    public function generateTicketsForOrder(Order $order): void
    {
        $this->createMissingTicketRows($order);
        $this->buildAssetsForOrder($order);
        $this->sendTicketsEmail($order->fresh());
    }

    public function generateMissingTicketsForOrder(Order $order): void
    {
        $this->generateTicketsForOrder($order);
    }

    /**
     * Réparation « sûre » depuis le back-office : lignes créées immédiatement,
     * fichiers délégués à la file d'attente.
     */
    public function repairMissingTicketsForOrder(Order $order): bool
    {
        try {
            DB::transaction(function () use ($order): void {
                $lockedOrder = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
                $this->createMissingTicketRows($lockedOrder);
            });

            GenerateOrderTickets::dispatch($order->id);

            return true;
        } catch (Throwable $e) {
            Log::error("Génération automatique des billets impossible pour la commande {$order->order_ref}", [
                'exception' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function sendTicketsEmail(Order $order): bool
    {
        $order->load('tickets', 'event', 'ticketType');

        $incomplete = $order->tickets->contains(
            fn (Ticket $ticket) => ! $ticket->pdf_path || ! Storage::disk('public')->exists($ticket->pdf_path)
        );

        if ($order->tickets->isEmpty() || $incomplete) {
            Log::warning("Email non envoyé : billets incomplets pour {$order->order_ref}");

            return false;
        }

        try {
            Mail::to($order->buyer_email)->queue(new TicketMail($order));

            return true;
        } catch (Throwable $e) {
            Log::error("Envoi des billets par email impossible pour la commande {$order->order_ref}", [
                'exception' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function generateUniqueCode(): string
    {
        do {
            $code = strtoupper(Str::random(8)).'-'.strtoupper(Str::random(8)).'-'.strtoupper(Str::random(8));
        } while (Ticket::where('code', $code)->exists());

        return $code;
    }

    /*
    |--------------------------------------------------------------------------
    | Fabrication du QR et de l'affiche
    |--------------------------------------------------------------------------
    */

    /**
     * QR au format SVG et non PNG.
     *
     * Trois gains d'un coup : le tracé reste net à n'importe quelle taille
     * d'impression (un PNG de 560 px devient flou agrandi), le fichier pèse
     * quelques kilo-octets au lieu de quelques dizaines, et surtout le backend
     * SVG de BaconQrCode ne réclame PAS l'extension Imagick — que le rendu PNG
     * exigeait, et qui manque sur beaucoup d'installations Windows.
     *
     * Noir sur blanc, volontairement : c'est le contraste le plus fiable pour
     * un scan de nuit avec un téléphone d'entrée de gamme. La couleur de la
     * catégorie s'exprime partout ailleurs sur le billet, y compris dans le
     * cadre qui entoure le QR.
     */
    protected function generateQrCode(Ticket $ticket): void
    {
        $path = "qrcodes/{$ticket->code}.svg";

        $qr = QrCode::format('svg')
            ->size(320)
            ->margin(1)
            ->errorCorrection('M')
            ->color(11, 13, 18)
            ->backgroundColor(255, 255, 255)
            ->generate($ticket->code);

        Storage::disk('public')->put($path, (string) $qr);
        $ticket->update(['qr_path' => $path]);
    }

    /**
     * Source du QR prête à poser dans le gabarit.
     *
     * Les billets générés avant le passage au SVG ont un .png : on détecte
     * l'extension plutôt que de la supposer, sinon leur régénération casserait.
     */
    protected function qrSource(Ticket $ticket): string
    {
        $bytes = Storage::disk('public')->get($ticket->qr_path);

        $mime = str_ends_with(strtolower($ticket->qr_path), '.svg')
            ? 'image/svg+xml'
            : 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /**
     * Échelles tentées successivement jusqu'à ce que le billet tienne sur une
     * page. La première suffit dans l'immense majorité des cas ; les suivantes
     * ne servent qu'aux données inhabituellement longues.
     */
    protected const PDF_SCALES = [1.0, 0.94, 0.88, 0.82, 0.76];

    protected function generatePdf(Ticket $ticket): void
    {
        $ticket->load('order.event', 'ticketType');

        $order = $ticket->order;
        $accent = $ticket->ticketType->color ?: $this->defaultColor;

        // Position du billet dans la commande : « 02/04 » sur l'affiche.
        $index = $order->tickets()->where('id', '<=', $ticket->id)->count();

        $data = [
            'ticket' => $ticket,
            'order' => $order,

            // Le QR est injecté en base64 : plus de chemin absolu à résoudre,
            // donc plus de dépendance au « chroot » dompdf ni aux antislashes
            // Windows.
            'qrSrc' => $this->qrSource($ticket),
            'poster' => $this->posterData($order->event),

            // Format du billet, piloté par config/ticket.php.
            'pageWidth' => (int) config('ticket.page.width', 105),
            'pageHeight' => (int) config('ticket.page.height', 182),

            'index' => $index,
            'total' => (int) $order->quantity,

            // Les champs libres sont tronqués ICI et non dans le gabarit : un
            // retour à la ligne imprévu décale tout le bas de la composition.
            // Les limites sont calées sur la largeur réelle de chaque colonne.
            'headline' => Str::limit($this->headline($order->event), 22, '…'),
            'subline' => Str::limit($order->event->artist ? $order->event->title : $order->event->description, 54, '…'),
            'venue' => Str::limit($order->event->venue, 30, '…'),
            'dateLabel' => $order->event->event_date->translatedFormat('d F Y'),
            'timeLabel' => $order->event->event_date->translatedFormat('H\hi').' · portes 1 h avant',
            'buyerName' => Str::limit($order->buyer_name, 22, '…'),
            'typeName' => Str::limit($ticket->ticketType->name, 16, '…'),

            // Couleur d'accent dérivée de la catégorie, éclaircie si besoin
            // pour rester lisible sur le fond sombre.
            'accent' => $this->readableOnDark($accent),

            // Bande métallisée : suite d'aplats, jamais un dégradé CSS.
            'foil' => $this->foilSteps($this->readableOnDark($accent), 26),

            // Filigrane : la catégorie en très grand derrière le titre. Un seul
            // mot, six caractères au plus — « Grand public » devenait « GRAND PU »
            // sur deux lignes, qui recouvraient tout le bloc d'informations.
            'ghost' => Str::limit(Str::upper(Str::before(trim($ticket->ticketType->name), ' ')), 6, ''),
            'serial' => $this->serial($ticket, $index),
        ];

        $output = $this->renderOnSinglePage($ticket, $data);

        $path = "tickets/{$ticket->code}.pdf";
        Storage::disk('public')->put($path, $output);
        $ticket->update(['pdf_path' => $path]);
    }

    /**
     * Rend le billet et GARANTIT qu'il tient sur une seule page.
     *
     * Estimer la hauteur des blocs à la main ne fonctionne pas : elle dépend des
     * métriques exactes de la police et de données saisies par l'organisateur.
     * On rend donc, on compte les pages, et on recommence à une échelle plus
     * petite tant que ça déborde. Toutes les dimensions du gabarit passent par
     * $px(), donc une seule variable pilote la composition entière.
     *
     * En pratique la première échelle passe presque toujours : le coût d'un
     * second rendu n'est payé que par les rares billets aux données longues.
     */
    protected function renderOnSinglePage(Ticket $ticket, array $data): string
    {
        $output = '';
        $pages = 0;

        foreach (self::PDF_SCALES as $scale) {
            $pdf = Pdf::loadView('tickets.pdf', $data + ['scale' => $scale])
                ->setOptions([
                    // Ce dossier DOIT exister et être accessible en écriture,
                    // sinon dompdf ré-analyse les polices DejaVu à chaque rendu.
                    'fontDir' => $this->fontDirectory(),
                    'fontCache' => $this->fontDirectory(),
                    // Désactivé par défaut par barryvdh : sans lui, chaque
                    // billet embarquait les polices DejaVu entières (~1,1 Mo).
                    'isFontSubsettingEnabled' => true,
                    'isRemoteEnabled' => false,
                    'defaultFont' => 'DejaVu Sans',
                    'dpi' => 96,
                ], true);

            $output = $pdf->output();
            $pages = $pdf->getDomPDF()->getCanvas()->get_page_count();

            if ($pages <= 1) {
                if ($scale < 1.0) {
                    Log::info("Billet {$ticket->code} réduit à ".round($scale * 100)." % pour tenir sur une page", [
                        'event' => $ticket->order->event->title,
                    ]);
                }

                return $output;
            }
        }

        // Toutes les échelles ont échoué : cas anormal (contenu ajouté au
        // gabarit sans réduction, ou données extrêmes). On livre quand même le
        // billet — mieux vaut deux pages que pas de billet du tout — mais on le
        // signale avec de quoi reproduire.
        Log::warning("Billet {$ticket->code} toujours sur {$pages} pages à l'échelle minimale", [
            'event' => $ticket->order->event->title,
            'venue' => $ticket->order->event->venue,
            'buyer' => $ticket->order->buyer_name,
        ]);

        return $output;
    }

    /**
     * Prépare l'affiche de l'événement pour le bandeau du billet.
     *
     * L'image est redimensionnée une seule fois puis mise en cache : envoyer un
     * JPEG de 4 Mo à dompdf multiplierait le temps de rendu par dix pour un
     * résultat identique à l'écran comme à l'impression.
     *
     * Renvoie null si l'événement n'a pas d'affiche — le gabarit bascule alors
     * sur un bandeau typographique.
     */
    protected function posterData(?Event $event): ?array
    {
        $path = $event?->image_path;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        try {
            $cacheKey = 'posters/ticket-'.md5($path.'|'.Storage::disk('public')->lastModified($path)).'.jpg';

            if (! Storage::disk('public')->exists($cacheKey)) {
                $resized = $this->resizeToWidth(Storage::disk('public')->get($path), 900);

                if ($resized === null) {
                    return null;
                }

                Storage::disk('public')->put($cacheKey, $resized);
            }

            return [
                'data' => base64_encode(Storage::disk('public')->get($cacheKey)),
                'mime' => 'image/jpeg',
            ];
        } catch (Throwable $e) {
            Log::warning("Affiche illisible pour l'événement {$event->id}", ['exception' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Redimensionne via GD si l'extension est disponible. Sans GD, on renvoie
     * l'original tant qu'il reste raisonnable, et null au-delà : mieux vaut un
     * billet sans affiche qu'un rendu qui n'aboutit jamais.
     */
    protected function resizeToWidth(string $bytes, int $targetWidth): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return strlen($bytes) <= 800_000 ? $bytes : null;
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);

        if ($width <= $targetWidth) {
            $canvas = $source;
        } else {
            $targetHeight = (int) round($height * $targetWidth / $width);
            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
            imagedestroy($source);
        }

        ob_start();
        imagejpeg($canvas, null, 82);
        $out = ob_get_clean();
        imagedestroy($canvas);

        return $out ?: null;
    }

    protected function fontDirectory(): string
    {
        $dir = storage_path('fonts');

        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /*
    |--------------------------------------------------------------------------
    | Couleurs
    |--------------------------------------------------------------------------
    */

    /**
     * Le billet est sur fond très sombre. Une catégorie configurée en bleu nuit
     * ou en bordeaux y serait illisible : on éclaircit la couleur jusqu'à ce
     * qu'elle ressorte, sans changer sa teinte.
     */
    protected function readableOnDark(string $hex): string
    {
        $color = $hex;
        $guard = 0;

        while ($this->luminance($color) < 0.42 && $guard++ < 12) {
            $color = $this->lighten($color, 0.12);
        }

        return $color;
    }

    /**
     * Titre principal du billet : le nom d'artiste s'il est renseigné, sinon
     * celui de l'événement.
     */
    protected function headline(Event $event): string
    {
        return $event->artist ?: $event->title;
    }

    /**
     * Suite d'aplats simulant un reflet métallique.
     *
     * dompdf rastérise les dégradés CSS pixel par pixel, ce qui coûte plusieurs
     * secondes pour une bande pleine largeur. Trente-quatre cellules de tableau
     * en aplats successifs produisent le même effet pour un coût nul.
     *
     * L'ondulation sinusoïdale, plutôt qu'une progression linéaire, est ce qui
     * fait lire la bande comme un reflet et non comme un simple fondu.
     *
     * @return array<int, string>
     */
    protected function foilSteps(string $hex, int $count): array
    {
        $steps = [];

        for ($i = 0; $i < $count; $i++) {
            $wave = (sin($i * 0.62) + 1) / 2; // 0 → 1

            $steps[] = $wave > 0.5
                ? $this->lighten($hex, ($wave - 0.5) * 1.5)
                : $this->darken($hex, (0.5 - $wave) * 1.4);
        }

        return $steps;
    }


    /**
     * Numéro de série lisible, dans l'esprit d'un titre imprimé : rang du billet
     * puis empreinte courte du code. Sert de repère à l'oral au contrôle, quand
     * le code complet est trop long à épeler.
     */
    protected function serial(Ticket $ticket, int $index): string
    {
        $fingerprint = strtoupper(substr(md5($ticket->code), 0, 6));

        return 'N° '.str_pad((string) $index, 4, '0', STR_PAD_LEFT).' · '.$fingerprint;
    }


    protected function luminance(string $hex): float
    {
        [$r, $g, $b] = $this->hexToRgb($hex);

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
    }

    protected function lighten(string $hex, float $percent): string
    {
        [$r, $g, $b] = $this->hexToRgb($hex);

        $r = (int) min(255, $r + (255 - $r) * $percent);
        $g = (int) min(255, $g + (255 - $g) * $percent);
        $b = (int) min(255, $b + (255 - $b) * $percent);

        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }

    protected function darken(string $hex, float $percent): string
    {
        [$r, $g, $b] = $this->hexToRgb($hex);

        $r = (int) max(0, $r * (1 - $percent));
        $g = (int) max(0, $g * (1 - $percent));
        $b = (int) max(0, $b * (1 - $percent));

        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }

    protected function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) !== 6) {
            $hex = 'F5573B';
        }

        return array_map('hexdec', str_split($hex, 2));
    }
}
