<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Toute écriture sur un portefeuille passe par ce service : le solde n'est jamais
 * modifié « à la main » ailleurs dans l'application. Chaque mouvement produit une
 * ligne dans wallet_transactions avec le solde résultant, ce qui rend l'évolution
 * du solde reconstituable et auditable.
 *
 * Deux natures de portefeuille, mêmes règles :
 *  - celui d'un artiste, crédité de sa part sur chaque vente ;
 *  - celui de la plateforme (compte superadmin), crédité des commissions.
 * Les deux peuvent demander un retrait par les mêmes moyens de versement.
 */
class WalletService
{
    /**
     * Crédite le portefeuille de l'artiste après le paiement d'une commande,
     * et celui de la plateforme pour la commission correspondante.
     *
     * Idempotent : l'index unique (order_id, type) en base garantit qu'un double
     * appel (webhook CinetPay rejoué + retour utilisateur, par exemple) ne crédite
     * pas deux fois la même vente.
     */
    public function creditForOrder(Order $order): ?WalletTransaction
    {
        $order->loadMissing('event.owner');

        $artist = $order->event?->owner;

        if (! $artist) {
            // Événement non rattaché à un compte artiste : rien à créditer.
            // Le superadmin peut réaffecter l'événement puis rejouer le crédit.
            Log::info('Vente sans artiste rattaché, portefeuille non crédité', [
                'order' => $order->order_ref,
                'event_id' => $order->event_id,
            ]);

            return null;
        }

        return DB::transaction(function () use ($order, $artist) {
            $wallet = $this->lockedWalletFor($artist);

            $already = WalletTransaction::where('order_id', $order->id)
                ->where('type', WalletTransaction::TYPE_SALE)
                ->exists();

            $artistTransaction = null;
            $commissionTransaction = null;

            $gross = (int) $order->total_amount;
            $rate = (int) ($artist->commission_rate ?? 0);
            $commission = (int) floor($gross * $rate / 100);
            $net = $gross - $commission;

            if (! $already) {
                $wallet->balance += $net;
                $wallet->total_earned += $net;
                $wallet->save();

                $artistTransaction = $wallet->transactions()->create([
                    'type' => WalletTransaction::TYPE_SALE,
                    'direction' => 'credit',
                    'amount' => $net,
                    'balance_after' => $wallet->balance,
                    'order_id' => $order->id,
                    'description' => "Vente {$order->quantity} billet(s) — {$order->order_ref}",
                    'meta' => [
                        'gross_amount' => $gross,
                        'commission_rate' => $rate,
                        'commission_amount' => $commission,
                        'quantity' => $order->quantity,
                        'event_id' => $order->event_id,
                    ],
                ]);
            }

            $commissionAlready = WalletTransaction::where('order_id', $order->id)
                ->where('type', WalletTransaction::TYPE_COMMISSION)
                ->exists();

            if ($commission > 0 && ! $commissionAlready) {
                $platform = $this->platformAccount();
                $platformWallet = $this->lockedWalletFor($platform);

                $platformWallet->balance += $commission;
                $platformWallet->total_earned += $commission;
                $platformWallet->save();

                $commissionTransaction = $platformWallet->transactions()->create([
                    'type' => WalletTransaction::TYPE_COMMISSION,
                    'direction' => 'credit',
                    'amount' => $commission,
                    'balance_after' => $platformWallet->balance,
                    'order_id' => $order->id,
                    'description' => "Commission plateforme — {$order->order_ref}",
                    'meta' => [
                        'gross_amount' => $gross,
                        'commission_rate' => $rate,
                        'artist_amount' => $net,
                        'artist_id' => $artist->id,
                        'quantity' => $order->quantity,
                        'event_id' => $order->event_id,
                    ],
                ]);
            }

            return $artistTransaction ?? $commissionTransaction;
        });
    }

    /**
     * Retire du solde le montant d'une commande finalement annulée / remboursée.
     * Le solde peut passer sous zéro si le bénéficiaire a déjà retiré l'argent :
     * on l'assume et on le rend visible plutôt que de masquer l'incohérence.
     */
    public function debitForRefund(Order $order, ?User $actor = null): ?WalletTransaction
    {
        $order->loadMissing('event.owner');
        $artist = $order->event?->owner;

        if (! $artist) {
            return null;
        }

        return DB::transaction(function () use ($order, $artist, $actor) {
            $wallet = $this->lockedWalletFor($artist);

            $sale = WalletTransaction::where('order_id', $order->id)
                ->where('type', WalletTransaction::TYPE_SALE)
                ->first();

            if (! $sale) {
                return null;
            }

            $already = WalletTransaction::where('order_id', $order->id)
                ->where('type', WalletTransaction::TYPE_REFUND)
                ->exists();

            if ($already) {
                return null;
            }

            $wallet->balance -= $sale->amount;
            $wallet->total_earned -= $sale->amount;
            $wallet->save();

            $refund = $wallet->transactions()->create([
                'type' => WalletTransaction::TYPE_REFUND,
                'direction' => 'debit',
                'amount' => $sale->amount,
                'balance_after' => $wallet->balance,
                'order_id' => $order->id,
                'created_by' => $actor?->id,
                'description' => "Remboursement commande {$order->order_ref}",
            ]);

            $commission = WalletTransaction::where('order_id', $order->id)
                ->where('type', WalletTransaction::TYPE_COMMISSION)
                ->first();

            $commissionRefunded = WalletTransaction::where('order_id', $order->id)
                ->where('type', WalletTransaction::TYPE_COMMISSION_REFUND)
                ->exists();

            if ($commission && ! $commissionRefunded) {
                $platform = $this->platformAccount();
                $platformWallet = $this->lockedWalletFor($platform);

                $platformWallet->balance -= $commission->amount;
                $platformWallet->total_earned -= $commission->amount;
                $platformWallet->save();

                $platformWallet->transactions()->create([
                    'type' => WalletTransaction::TYPE_COMMISSION_REFUND,
                    'direction' => 'debit',
                    'amount' => $commission->amount,
                    'balance_after' => $platformWallet->balance,
                    'order_id' => $order->id,
                    'created_by' => $actor?->id,
                    'description' => "Annulation commission {$order->order_ref}",
                ]);
            }

            return $refund;
        });
    }

    /**
     * Demande de retrait : le montant quitte immédiatement le solde disponible
     * pour rejoindre le « en cours », afin qu'il ne puisse pas être demandé deux fois.
     *
     * Identique pour un artiste et pour le compte plateforme.
     */
    public function requestWithdrawal(User $beneficiary, int $amount, array $details): Withdrawal
    {
        return DB::transaction(function () use ($beneficiary, $amount, $details) {
            $wallet = $this->lockedWalletFor($beneficiary);

            $minimum = (int) config('payouts.min_amount', 1000);

            if ($amount < $minimum) {
                throw ValidationException::withMessages([
                    'amount' => ["Le montant minimum d'un retrait est de {$minimum} FCFA."],
                ]);
            }

            if ($amount > $wallet->balance) {
                throw ValidationException::withMessages([
                    'amount' => ["Solde insuffisant : disponible {$wallet->balance} FCFA."],
                ]);
            }

            $withdrawal = Withdrawal::create([
                'reference' => 'WD-'.strtoupper(Str::random(10)),
                'user_id' => $beneficiary->id,
                'wallet_id' => $wallet->id,
                'amount' => $amount,
                'method' => $details['method'] ?? 'orange_money',
                'account_name' => $details['account_name'] ?? $beneficiary->name,
                'account_number' => $details['account_number'] ?? $beneficiary->phone,
                'details' => $details['details'] ?? null,
                'status' => Withdrawal::STATUS_PENDING,
            ]);

            $wallet->balance -= $amount;
            $wallet->pending_balance += $amount;
            $wallet->save();

            $wallet->transactions()->create([
                'type' => WalletTransaction::TYPE_WITHDRAWAL,
                'direction' => 'debit',
                'amount' => $amount,
                'balance_after' => $wallet->balance,
                'withdrawal_id' => $withdrawal->id,
                'created_by' => $beneficiary->id,
                'description' => "Demande de retrait {$withdrawal->reference}",
            ]);

            return $withdrawal;
        });
    }

    /**
     * Le superadmin valide la demande : l'argent reste « en cours » jusqu'au
     * versement effectif (markAsPaid).
     */
    public function approveWithdrawal(Withdrawal $withdrawal, User $actor, ?string $note = null): Withdrawal
    {
        abort_unless($withdrawal->status === Withdrawal::STATUS_PENDING, 422, 'Cette demande a déjà été traitée.');

        $withdrawal->update([
            'status' => Withdrawal::STATUS_APPROVED,
            'note' => $note,
            'processed_by' => $actor->id,
            'processed_at' => now(),
        ]);

        return $withdrawal;
    }

    /**
     * Versement effectué : le montant sort définitivement du « en cours ».
     */
    public function markWithdrawalAsPaid(Withdrawal $withdrawal, User $actor, ?string $note = null): Withdrawal
    {
        abort_unless(
            in_array($withdrawal->status, [Withdrawal::STATUS_PENDING, Withdrawal::STATUS_APPROVED], true),
            422,
            'Cette demande a déjà été traitée.'
        );

        return DB::transaction(function () use ($withdrawal, $actor, $note) {
            $wallet = Wallet::whereKey($withdrawal->wallet_id)->lockForUpdate()->firstOrFail();

            $wallet->pending_balance -= $withdrawal->amount;
            $wallet->total_withdrawn += $withdrawal->amount;
            $wallet->save();

            $withdrawal->update([
                'status' => Withdrawal::STATUS_PAID,
                'note' => $note ?: $withdrawal->note,
                'processed_by' => $actor->id,
                'processed_at' => now(),
            ]);

            return $withdrawal;
        });
    }

    /**
     * Refus : le montant réservé retourne au solde disponible du bénéficiaire.
     */
    public function rejectWithdrawal(Withdrawal $withdrawal, User $actor, ?string $note = null): Withdrawal
    {
        abort_unless(
            in_array($withdrawal->status, [Withdrawal::STATUS_PENDING, Withdrawal::STATUS_APPROVED], true),
            422,
            'Cette demande a déjà été traitée.'
        );

        return DB::transaction(function () use ($withdrawal, $actor, $note) {
            $wallet = Wallet::whereKey($withdrawal->wallet_id)->lockForUpdate()->firstOrFail();

            $wallet->pending_balance -= $withdrawal->amount;
            $wallet->balance += $withdrawal->amount;
            $wallet->save();

            $withdrawal->update([
                'status' => Withdrawal::STATUS_REJECTED,
                'note' => $note,
                'processed_by' => $actor->id,
                'processed_at' => now(),
            ]);

            $wallet->transactions()->create([
                'type' => WalletTransaction::TYPE_WITHDRAWAL_REFUND,
                'direction' => 'credit',
                'amount' => $withdrawal->amount,
                'balance_after' => $wallet->balance,
                'withdrawal_id' => $withdrawal->id,
                'created_by' => $actor->id,
                'description' => "Retrait {$withdrawal->reference} refusé — montant recrédité",
            ]);

            return $withdrawal;
        });
    }

    /**
     * Correction manuelle par le superadmin (régularisation, prime, pénalité…).
     */
    public function adjust(User $artist, int $signedAmount, string $description, User $actor): WalletTransaction
    {
        return DB::transaction(function () use ($artist, $signedAmount, $description, $actor) {
            $wallet = $this->lockedWalletFor($artist);

            $wallet->balance += $signedAmount;
            $wallet->save();

            return $wallet->transactions()->create([
                'type' => WalletTransaction::TYPE_ADJUSTMENT,
                'direction' => $signedAmount < 0 ? 'debit' : 'credit',
                'amount' => abs($signedAmount),
                'balance_after' => $wallet->balance,
                'created_by' => $actor->id,
                'description' => $description,
            ]);
        });
    }

    /**
     * Série journalière du solde, pour la courbe d'évolution du frontend.
     *
     * @return array<int, array{date: string, credit: int, debit: int, balance: int}>
     */
    public function dailyHistory(Wallet $wallet, int $days = 30): array
    {
        $since = now()->subDays($days - 1)->startOfDay();

        // Solde au début de la fenêtre : dernier solde connu avant $since.
        $opening = (int) (WalletTransaction::where('wallet_id', $wallet->id)
            ->where('created_at', '<', $since)
            ->latest('id')
            ->value('balance_after') ?? 0);

        $rows = WalletTransaction::where('wallet_id', $wallet->id)
            ->where('created_at', '>=', $since)
            ->orderBy('id')
            ->get(['direction', 'amount', 'created_at']);

        $byDay = [];
        foreach ($rows as $row) {
            $key = $row->created_at->toDateString();
            $byDay[$key] ??= ['credit' => 0, 'debit' => 0];
            $byDay[$key][$row->direction === 'debit' ? 'debit' : 'credit'] += (int) $row->amount;
        }

        $series = [];
        $balance = $opening;

        for ($i = 0; $i < $days; $i++) {
            $date = $since->copy()->addDays($i)->toDateString();
            $credit = $byDay[$date]['credit'] ?? 0;
            $debit = $byDay[$date]['debit'] ?? 0;
            $balance += $credit - $debit;

            $series[] = [
                'date' => $date,
                'credit' => $credit,
                'debit' => $debit,
                'balance' => $balance,
            ];
        }

        return $series;
    }

    /**
     * Portefeuille de la plateforme, créé à la volée si besoin. Public : le
     * tableau de bord superadmin et la commande wallets:sync s'en servent.
     */
    public function platformWallet(): Wallet
    {
        return $this->platformAccount()->walletOrCreate();
    }

    /**
     * Compte qui encaisse les commissions : le superadmin (le plus ancien s'il
     * y en a plusieurs, pour que la destination reste stable dans le temps).
     */
    public function platformAccount(): User
    {
        return User::where('role', User::ROLE_SUPERADMIN)
            ->orWhere('role', 'admin')
            ->orderByRaw("CASE WHEN role = ? THEN 0 ELSE 1 END", [User::ROLE_SUPERADMIN])
            ->orderBy('id')
            ->firstOrFail();
    }

    public function isPlatformAccount(User $user): bool
    {
        return $this->platformAccount()->id === $user->id;
    }

    protected function lockedWalletFor(User $user): Wallet
    {
        // firstOrCreate hors verrou puis relecture verrouillée : on garantit
        // l'existence du portefeuille avant de poser le verrou de ligne.
        $user->walletOrCreate();

        return Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
    }
}
