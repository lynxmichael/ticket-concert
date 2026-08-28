<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Console\Command;

/**
 * Rattrape les ventes payées avant l'introduction des portefeuilles (ou passées
 * pendant une panne) et qui n'ont jamais crédité l'artiste ni la plateforme.
 *
 *   php artisan wallets:sync          (simulation)
 *   php artisan wallets:sync --fix    (applique)
 */
class SyncWallets extends Command
{
    protected $signature = 'wallets:sync {--fix : Applique les crédits manquants}';

    protected $description = 'Crédite les portefeuilles (artistes et plateforme) pour les ventes payées non encore comptabilisées';

    public function handle(WalletService $wallets): int
    {
        $fix = $this->option('fix');

        // Le compte plateforme encaisse les commissions : son portefeuille doit
        // exister avant la première vente, sinon le crédit est perdu.
        $platform = $wallets->platformAccount();

        if (! $platform->wallet) {
            $this->line("Portefeuille plateforme manquant pour {$platform->email}".($fix ? ' — créé' : ''));
            if ($fix) {
                $platform->walletOrCreate();
            }
        }

        // Chaque artiste doit avoir un portefeuille, même sans vente.
        User::artists()->whereDoesntHave('wallet')->each(function (User $artist) use ($fix) {
            if ($fix) {
                $artist->walletOrCreate();
            }
            $this->line("Portefeuille manquant pour {$artist->email}".($fix ? ' — créé' : ''));
        });

        $creditedOrderIds = WalletTransaction::where('type', WalletTransaction::TYPE_SALE)
            ->whereNotNull('order_id')
            ->pluck('order_id');

        $orders = Order::where('status', 'paid')
            ->whereNotIn('id', $creditedOrderIds)
            ->whereHas('event', fn ($q) => $q->whereNotNull('user_id'))
            ->with('event.owner')
            ->get();

        if ($orders->isEmpty()) {
            $this->info('Tous les portefeuilles sont à jour.');

            return self::SUCCESS;
        }

        $totalNet = 0;
        $totalCommission = 0;

        foreach ($orders as $order) {
            $rate = (int) ($order->event->owner->commission_rate ?? 0);
            $commission = (int) floor($order->total_amount * $rate / 100);
            $net = $order->total_amount - $commission;

            $totalNet += $net;
            $totalCommission += $commission;

            $this->line("  {$order->order_ref} — {$order->event->owner->displayName()} : +{$net} FCFA "
                ."(commission plateforme {$commission} FCFA à {$rate} %)");

            if ($fix) {
                $wallets->creditForOrder($order);
            }
        }

        $verb = $fix ? 'crédités' : 'à créditer';
        $this->info("{$orders->count()} vente(s) : {$totalNet} FCFA {$verb} aux artistes, "
            ."{$totalCommission} FCFA {$verb} à la plateforme.");

        if (! $fix) {
            $this->comment('Relancez avec --fix pour appliquer.');
        }

        return self::SUCCESS;
    }
}
