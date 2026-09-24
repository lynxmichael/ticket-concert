<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckinController extends Controller
{
    /**
     * Valide un billet scanné (QR) ou saisi manuellement à l'entrée.
     * Verrouillage en base pour empêcher deux scans simultanés du même billet.
     */
    public function checkin(Request $request)
    {
        $request->validate([
            'code' => ['required', 'string', 'max:255'],
            // Mode « vérification seule » : renvoie l'état du billet sans le consommer.
            'preview' => ['sometimes', 'boolean'],
        ]);

        $code = $this->normalizeCode($request->input('code'));

        if ($code === '') {
            return response()->json(['status' => 'invalid', 'message' => 'Code vide.'], 422);
        }

        return DB::transaction(function () use ($request, $code) {
            $ticket = $this->findTicket($code);

            if (! $ticket) {
                return response()->json([
                    'status' => 'invalid',
                    'message' => 'Billet introuvable. Vérifiez le code saisi.',
                    'code' => $code,
                ], 404);
            }

            $user = $request->user();

            // Cloisonnement du contrôle à l'entrée.
            //
            // La version précédente exemptait le rôle `staff` de toute
            // vérification : n'importe quel agent pouvait donc scanner — et
            // consommer — les billets de n'importe quel artiste de la
            // plateforme. Le périmètre est désormais résolu par
            // User::artistScopeId() :
            //   superadmin → null, aucune restriction
            //   artiste    → ses propres événements
            //   agent      → les événements de l'artiste qui l'a créé
            //   agent sans rattachement → 0, donc aucun événement
            $scopeId = $user->artistScopeId();

            if ($scopeId !== null && $ticket->order->event->user_id !== $scopeId) {
                return response()->json([
                    'status' => 'invalid',
                    'message' => "Ce billet appartient à l'événement d'un autre artiste.",
                ], 403);
            }

            $payload = [
                'code' => $ticket->code,
                'type' => $ticket->ticketType?->name,
                'color' => $ticket->ticketType?->color,
                'event' => $ticket->order->event->title,
                'artist' => $ticket->order->event->artistName(),
                'buyer' => $ticket->order->buyer_name,
                'order_ref' => $ticket->order->order_ref,
            ];

            if ($ticket->order->status !== 'paid') {
                return response()->json([
                    'status' => 'invalid',
                    'message' => 'Ce billet correspond à une commande non payée.',
                    'ticket' => $payload,
                ], 422);
            }

            if ($ticket->status === 'cancelled') {
                return response()->json([
                    'status' => 'invalid',
                    'message' => 'Ce billet a été annulé.',
                    'ticket' => $payload,
                ], 422);
            }

            if ($ticket->status === 'used') {
                return response()->json([
                    'status' => 'already_used',
                    'message' => 'Billet déjà scanné le '.$ticket->used_at?->format('d/m/Y à H:i'),
                    'ticket' => $payload,
                ], 409);
            }

            if ($request->boolean('preview')) {
                return response()->json([
                    'status' => 'valid',
                    'message' => 'Billet valide (non consommé).',
                    'ticket' => $payload,
                ]);
            }

            $ticket->update([
                'status' => 'used',
                'used_at' => now(),
                'checked_in_by' => $user->id,
            ]);

            return response()->json([
                'status' => 'valid',
                'message' => 'Accès autorisé',
                'ticket' => $payload,
            ]);
        });
    }

    /**
     * Recherche tolérante du billet.
     *
     * La saisie manuelle échouait dès que le code n'était pas tapé exactement comme
     * stocké : minuscules, tirets oubliés, espaces collés par un copier-coller, ou
     * QR contenant une URL complète. On tente donc, dans l'ordre :
     *   1. le code exact,
     *   2. le code comparé sans tirets ni espaces.
     */
    protected function findTicket(string $code): ?Ticket
    {
        $relations = ['order.event', 'ticketType'];

        $ticket = Ticket::where('code', $code)
            ->lockForUpdate()
            ->with($relations)
            ->first();

        if ($ticket) {
            return $ticket;
        }

        $bare = str_replace('-', '', $code);

        return Ticket::whereRaw("UPPER(REPLACE(code, '-', '')) = ?", [$bare])
            ->lockForUpdate()
            ->with($relations)
            ->first();
    }

    /**
     * Nettoie ce qui arrive du lecteur QR ou du clavier :
     * espaces, retours ligne, minuscules, et URL éventuelle autour du code.
     */
    protected function normalizeCode(string $raw): string
    {
        $code = trim($raw);

        // Certains QR encodent une URL (ex : https://site/billets/ABC-DEF-GHI).
        if (str_contains($code, '/')) {
            $segments = array_filter(explode('/', $code));
            $code = (string) end($segments);
        }

        // Un éventuel ?query= est ignoré.
        $code = explode('?', $code)[0];

        // Espaces internes supprimés (copier-coller depuis un PDF).
        $code = preg_replace('/\s+/', '', $code) ?? '';

        return strtoupper($code);
    }
}
