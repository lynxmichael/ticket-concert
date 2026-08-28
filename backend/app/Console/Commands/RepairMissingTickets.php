<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\TicketService;
use Illuminate\Console\Command;

/**
 * Répare les commandes payées dont les billets n'ont pas été générés (ou l'ont été
 * partiellement), typiquement à cause du rollback provoqué par la table 'jobs'
 * manquante. Génère les billets absents et renvoie l'email au client.
 *
 *   php artisan tickets:repair            (liste ce qui serait fait)
 *   php artisan tickets:repair --fix      (applique)
 */
class RepairMissingTickets extends Command
{
    protected $signature = 'tickets:repair {--fix : Applique les corrections} {--resend : Renvoie aussi l\'email au client}';

    protected $description = 'Régénère les billets manquants des commandes payées';

    public function handle(TicketService $tickets): int
    {
        $orders = Order::where('status', 'paid')
            ->withCount('tickets')
            // Un billet peut exister (tickets_count = quantity) mais sans son
            // QR/PDF si leur génération avait échoué — voir
            // TicketService::ensureAssets.
            ->withCount(['tickets as tickets_incomplete_count' => fn ($q) => $q
                ->whereNull('qr_path')->orWhereNull('pdf_path')])
            ->get()
            ->filter(fn (Order $order) => $order->tickets_count < $order->quantity
                || $order->tickets_incomplete_count > 0);

        if ($orders->isEmpty()) {
            $this->info('Aucune commande payée avec des billets manquants ou incomplets.');

            return self::SUCCESS;
        }

        $this->warn("{$orders->count()} commande(s) payée(s) avec des billets manquants ou incomplets :");

        foreach ($orders as $order) {
            $missing = $order->quantity - $order->tickets_count;
            $this->line(
                "  {$order->order_ref} — {$order->tickets_count}/{$order->quantity} billet(s), "
                ."{$missing} à générer, {$order->tickets_incomplete_count} QR/PDF à régénérer"
            );
        }

        if (! $this->option('fix')) {
            $this->comment('Relancez avec --fix pour générer les billets manquants.');

            return self::SUCCESS;
        }

        $created = 0;
        $filesRegenerated = 0;

        foreach ($orders as $order) {
            // On ne régénère que ce qui manque : les billets déjà remis au client
            // (et leur code imprimé) doivent rester valables.
            $tickets->generateMissingTicketsForOrder($order);

            if ($this->option('resend')) {
                $tickets->sendTicketsEmail($order->fresh());
            }

            $created += $order->quantity - $order->tickets_count;
            $filesRegenerated += $order->tickets_incomplete_count;
        }

        $this->info("{$created} billet(s) créé(s), {$filesRegenerated} QR/PDF régénéré(s).");

        return self::SUCCESS;
    }
}