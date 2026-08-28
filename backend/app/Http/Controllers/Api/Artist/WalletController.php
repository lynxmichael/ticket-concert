<?php

namespace App\Http\Controllers\Api\Artist;

use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
use App\Services\PayoutMethods;
use App\Services\WalletService;
use Illuminate\Http\Request;

/**
 * Portefeuille personnel — même contrôleur pour l'artiste et pour le compte
 * plateforme (superadmin).
 *
 * L'artiste y voit sa part sur chaque vente, le superadmin y voit les
 * commissions encaissées. Les deux retirent par les mêmes moyens de versement.
 * Le namespace « Artist » est conservé pour ne pas casser les imports existants.
 */
class WalletController extends Controller
{
    public function __construct(
        protected WalletService $wallets,
        protected PayoutMethods $payouts
    ) {
    }

    /**
     * Moyens de versement disponibles. Le formulaire de retrait du frontend se
     * construit à partir de cette réponse — rien n'est codé en dur côté React.
     */
    public function methods()
    {
        return response()->json([
            'min_amount' => $this->payouts->minAmount(),
            'groups' => config('payouts.groups'),
            'methods' => $this->payouts->all(),
        ]);
    }

    /**
     * Vue d'ensemble du portefeuille : solde, cumuls et courbe d'évolution.
     */
    public function show(Request $request)
    {
        $user = $request->user();
        $wallet = $user->walletOrCreate();
        $isPlatform = $user->isSuperAdmin() && $this->wallets->isPlatformAccount($user);

        $days = (int) $request->integer('days', 30);
        $days = max(7, min($days, 180));

        return response()->json([
            'kind' => $isPlatform ? 'platform' : 'artist',
            'balance' => $wallet->balance,
            'pending_balance' => $wallet->pending_balance,
            'total_earned' => $wallet->total_earned,
            'total_withdrawn' => $wallet->total_withdrawn,
            'currency' => $wallet->currency,
            'commission_rate' => $isPlatform ? null : (int) $user->commission_rate,
            // Pour la plateforme, le cumul des commissions encaissées est
            // l'indicateur qui parle, pas un taux.
            'commission_earned' => $isPlatform
                ? (int) WalletTransaction::where('wallet_id', $wallet->id)
                    ->where('type', WalletTransaction::TYPE_COMMISSION)
                    ->sum('amount')
                : null,
            'history' => $this->wallets->dailyHistory($wallet, $days),
        ]);
    }

    /**
     * Historique détaillé, paginé : chaque ligne porte le solde résultant,
     * ce qui permet de suivre l'évolution mouvement par mouvement.
     */
    public function transactions(Request $request)
    {
        $wallet = $request->user()->walletOrCreate();

        $query = $wallet->transactions()->with('order:id,order_ref,buyer_name,event_id');

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        return response()->json($query->paginate(25));
    }

    public function withdrawals(Request $request)
    {
        return response()->json(
            $request->user()->withdrawals()->latest()->paginate(20)
        );
    }

    public function requestWithdrawal(Request $request)
    {
        $user = $request->user();
        $wallet = $user->walletOrCreate();

        // Les règles dépendent du moyen choisi : un numéro mobile money, un IBAN
        // et les 4 chiffres d'une carte ne se valident pas de la même façon.
        $validated = $request->validate(
            $this->payouts->rules($request->input('method'), $wallet->balance),
            $this->payouts->messages()
        );

        // Une seule demande en attente à la fois : évite les demandes empilées
        // que le superadmin devrait démêler manuellement.
        $pending = $user->withdrawals()
            ->whereIn('status', [Withdrawal::STATUS_PENDING, Withdrawal::STATUS_APPROVED])
            ->exists();

        abort_if($pending, 422, 'Vous avez déjà une demande de retrait en cours de traitement.');

        $normalized = $this->payouts->normalize($validated['method'], $validated);

        $withdrawal = $this->wallets->requestWithdrawal($user, (int) $validated['amount'], [
            'method' => $validated['method'],
            'account_name' => $validated['account_name'],
            'account_number' => $normalized['account_number'],
            'details' => $normalized['details'],
        ]);

        return response()->json($withdrawal, 201);
    }
}
