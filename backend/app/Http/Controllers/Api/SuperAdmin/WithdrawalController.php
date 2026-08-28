<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WithdrawalController extends Controller
{
    public function __construct(protected WalletService $wallets)
    {
    }

    public function index(Request $request)
    {
        $query = Withdrawal::with('user:id,name,stage_name,email,phone,role', 'processedBy:id,name');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Permet de filtrer les retraits de commissions de la plateforme.
        if ($request->filled('scope')) {
            $platformId = $this->wallets->platformAccount()->id;

            $request->scope === 'platform'
                ? $query->where('user_id', $platformId)
                : $query->where('user_id', '!=', $platformId);
        }

        return response()->json($query->latest()->paginate(25));
    }

    public function approve(Request $request, Withdrawal $withdrawal)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        $this->guardSelfProcessing($request, $withdrawal, 'approve');

        return response()->json(
            $this->wallets->approveWithdrawal($withdrawal, $request->user(), $data['note'] ?? null)
        );
    }

    public function markAsPaid(Request $request, Withdrawal $withdrawal)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        $this->guardSelfProcessing($request, $withdrawal, 'pay');

        return response()->json(
            $this->wallets->markWithdrawalAsPaid($withdrawal, $request->user(), $data['note'] ?? null)
        );
    }

    public function reject(Request $request, Withdrawal $withdrawal)
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);

        $this->guardSelfProcessing($request, $withdrawal, 'reject');

        return response()->json(
            $this->wallets->rejectWithdrawal($withdrawal, $request->user(), $data['note'])
        );
    }

    /**
     * Le superadmin dispose maintenant d'un portefeuille : il peut donc se
     * retrouver à valider sa propre demande de retrait. Règle du double regard :
     *
     *  - s'il existe un autre superadmin, c'est à lui de traiter la demande ;
     *  - s'il est seul, on laisse passer — sinon les commissions seraient
     *    inretirables — mais l'opération est tracée comme auto-traitée, dans le
     *    journal et dans `details`, pour rester visible lors d'un audit.
     */
    protected function guardSelfProcessing(Request $request, Withdrawal $withdrawal, string $action): void
    {
        $actor = $request->user();

        if ($withdrawal->user_id !== $actor->id) {
            return;
        }

        $anotherSuperAdminExists = User::whereIn('role', [User::ROLE_SUPERADMIN, 'admin'])
            ->where('id', '!=', $actor->id)
            ->where('is_active', true)
            ->exists();

        abort_if(
            $anotherSuperAdminExists,
            422,
            "Vous ne pouvez pas traiter votre propre demande de retrait : un autre superadmin doit la valider."
        );

        Log::warning('Retrait auto-traité par le seul superadmin du système', [
            'withdrawal' => $withdrawal->reference,
            'action' => $action,
            'user_id' => $actor->id,
            'amount' => $withdrawal->amount,
        ]);

        $withdrawal->forceFill([
            'details' => array_merge($withdrawal->details ?? [], [
                'self_processed' => true,
                'self_processed_at' => now()->toIso8601String(),
            ]),
        ])->save();
    }
}
