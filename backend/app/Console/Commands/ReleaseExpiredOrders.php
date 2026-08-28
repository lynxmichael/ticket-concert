<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReleaseExpiredOrders extends Command
{
    protected $signature = 'orders:release-expired {--minutes=30}';

    protected $description = "Annule les commandes restées 'pending' trop longtemps et libère le stock réservé";

    public function handle(): int
    {
        $minutes = (int) $this->option('minutes');

        // On ne récupère que les identifiants ici : le statut réel de chaque commande
        // est re-vérifié sous verrou juste avant modification (voir commentaire ci-dessous).
        $ids = Order::where('status', 'pending')
            ->where('created_at', '<', now()->subMinutes($minutes))
            ->pluck('id');

        $released = 0;

        foreach ($ids as $id) {
            $released += DB::transaction(function () use ($id) {
                // lockForUpdate() + re-vérification du statut à l'intérieur de la transaction :
                // sans cela, une commande confirmée payée (webhook CinetPay ou retour utilisateur)
                // entre la lecture ci-dessus et ce traitement pouvait être écrasée en "cancelled"
                // et son stock décrémenté une seconde fois, alors que des billets avaient déjà
                // été émis (race condition / TOCTOU).
                $order = Order::where('id', $id)->lockForUpdate()->first();

                if (! $order || $order->status !== 'pending') {
                    return 0;
                }

                $order->ticketType()->decrement('quantity_sold', $order->quantity);
                $order->update(['status' => 'cancelled']);

                return 1;
            });
        }

        $this->info("{$released} commande(s) expirée(s) annulée(s).");

        return self::SUCCESS;
    }
}
