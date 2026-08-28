<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Services\TicketService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class TicketController extends Controller
{
    /**
     * Télécharge le PDF d'un billet, et le fabrique s'il n'existe pas encore.
     *
     * C'est le filet de sécurité du fonctionnement en deux temps : la
     * confirmation de paiement ne crée que les lignes de billets, la fabrication
     * des QR/PDF revient au job GenerateOrderTickets. Sans worker actif, le
     * client obtiendrait un 404 sur un billet pourtant payé — on rend donc la
     * main à TicketService ici, dans une requête isolée où un rendu long est
     * sans conséquence.
     */
    public function downloadPdf(string $code, TicketService $ticketService)
    {
        $ticket = Ticket::where('code', $code)->firstOrFail();

        // Storage::disk() est typé comme renvoyant le contrat Filesystem, qui ne
        // déclare pas download(). L'annotation évite un faux positif de l'analyse
        // statique sans rien changer à l'exécution.
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        if (! $ticket->pdf_path || ! $disk->exists($ticket->pdf_path)) {
            // Le rendu dompdf prend plusieurs secondes sur une machine modeste,
            // davantage au tout premier billet tant que storage/fonts est vide.
            // On relève la limite pour cette requête uniquement.
            @set_time_limit(180);

            try {
                $ticketService->ensureAssets($ticket);
                $ticket->refresh();
            } catch (Throwable $e) {
                Log::error("Fabrication à la volée du billet {$code} impossible", [
                    'exception' => $e->getMessage(),
                ]);

                // 503 et non 404 : le billet existe bel et bien, c'est sa
                // fabrication qui a échoué. Le client peut réessayer.
                abort(503, 'Le billet est en cours de préparation, réessayez dans un instant.');
            }
        }

        abort_unless(
            $ticket->pdf_path && $disk->exists($ticket->pdf_path),
            404,
            'Billet indisponible pour le moment, réessayez dans un instant.'
        );

        return $disk->download($ticket->pdf_path, "billet-{$ticket->code}.pdf");
    }
}
