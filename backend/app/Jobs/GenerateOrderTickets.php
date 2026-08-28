<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\TicketService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Fabrique les QR/PDF d'une commande et envoie l'email, en dehors de la requête
 * de paiement. C'est ici, et nulle part ailleurs, que le temps de rendu dompdf
 * a le droit d'être long.
 *
 * On transporte un simple identifiant plutôt que le modèle sérialisé : le job est
 * mis en file APRÈS le commit, mais un identifiant reste valable même si le
 * worker démarre bien plus tard.
 *
 * Nécessite un worker actif : php artisan queue:work
 * Sans worker, rien n'est perdu : les billets existent déjà en base et le PDF
 * sera fabriqué à la volée au premier téléchargement (voir TicketController).
 */
class GenerateOrderTickets implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $orderId)
    {
    }

    public function handle(TicketService $tickets): void
    {
        $order = Order::find($this->orderId);

        if (! $order || $order->status !== 'paid') {
            return;
        }

        $tickets->createMissingTicketRows($order);
        $tickets->buildAssetsForOrder($order);
        $tickets->sendTicketsEmail($order->fresh());
    }
}
