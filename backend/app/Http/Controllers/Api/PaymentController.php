<?php

namespace App\Http\Controllers\Api;

use App\Jobs\GenerateOrderTickets;
use App\Models\Order;
use App\Services\CinetPayService;
use App\Services\TicketService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends BaseController
{
    public function __construct(
        protected CinetPayService $cinetPay,
        protected TicketService $ticketService,
        protected WalletService $walletService
    ) {
    }

    /**
     * Démarre le paiement pour une commande en attente.
     * En mode démo, redirige vers le simulateur du frontend au lieu de CinetPay.
     */
    public function initiate(Order $order)
    {
        abort_unless($order->status === 'pending', 422, 'Cette commande a déjà été traitée.');

        if (config('cinetpay.mode') === 'demo') {
            $demoUrl = rtrim(config('cinetpay.frontend_url'), '/')."/paiement/demo/{$order->order_ref}";

            return response()->json(['payment_url' => $demoUrl]);
        }

        $result = $this->cinetPay->initiatePayment([
            'transaction_id' => $order->order_ref,
            'amount' => $order->total_amount,
            'currency' => $order->currency,
            'description' => "Billets - {$order->event->title}",
            'customer_name' => $order->buyer_name,
            'customer_email' => $order->buyer_email,
            'customer_phone_number' => $order->buyer_phone,
            'return_url' => rtrim(config('cinetpay.return_url'), '/').'/'.$order->order_ref,
        ]);

        if (($result['code'] ?? null) !== '201') {
            Log::warning('CinetPay initiation refusée', ['order' => $order->order_ref, 'result' => $result]);

            return response()->json(['message' => "Impossible d'initier le paiement pour le moment."], 422);
        }

        return response()->json(['payment_url' => $result['data']['payment_url']]);
    }

    /**
     * Webhook silencieux appelé par CinetPay. On ne fait JAMAIS confiance au contenu du POST :
     * on se contente de déclencher une vérification côté serveur avec /payment/check.
     */
    public function notify(Request $request)
    {
        $transactionId = $request->input('cpm_trans_id') ?? $request->input('transaction_id');

        if (! $transactionId) {
            return response()->json(['message' => 'transaction_id manquant'], 400);
        }

        $this->confirmPayment($transactionId);

        return response()->json(['message' => 'ok']);
    }

    /**
     * Appelé par le frontend quand l'utilisateur revient de CinetPay, pour afficher le résultat.
     *
     * IMPORTANT : cette route ne fabrique plus aucun PDF. Elle se contente de
     * garantir que les LIGNES de billets existent (opération instantanée) et
     * renvoie les liens. Le PDF est fabriqué par le worker, ou à la volée au
     * premier téléchargement. C'est ce qui empêche la page de retour de rester
     * bloquée puis d'expirer côté navigateur.
     */
    public function returnUrl(Request $request, string $orderRef)
    {
        $order = Order::where('order_ref', $orderRef)->firstOrFail();

        if ($order->status === 'pending') {
            $this->confirmPayment($orderRef);
            $order->refresh();
        }

        if ($order->status === 'paid') {
            $created = DB::transaction(function () use ($order) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

                return $this->ticketService->createMissingTicketRows($locked);
            });

            if ($created > 0) {
                GenerateOrderTickets::dispatch($order->id);
            }
        }

        return response()->json([
            'order_ref' => $order->order_ref,
            'status' => $order->status,
            'tickets' => $order->status === 'paid'
                ? $order->tickets()
                    ->orderBy('id')
                    ->get(['code'])
                    ->map(fn ($ticket) => [
                        'code' => $ticket->code,
                        'download_url' => url("/api/tickets/{$ticket->code}/pdf"),
                    ])
                : [],
        ]);
    }

    /**
     * Confirme (ou échoue) un paiement en mode démo, appelé par le simulateur du frontend.
     * Verrouillé côté serveur : ne fonctionne que si PAYMENT_MODE=demo, impossible à
     * déclencher en production même en devinant l'URL.
     */
    public function demoConfirm(Request $request, string $orderRef)
    {
        abort_unless(config('cinetpay.mode') === 'demo', 403, 'Le mode démo est désactivé sur ce serveur.');

        $request->validate(['result' => ['required', 'in:success,failed']]);

        $paidOrderId = DB::transaction(function () use ($orderRef, $request) {
            $order = Order::where('order_ref', $orderRef)->lockForUpdate()->first();

            if (! $order || $order->status !== 'pending') {
                return null;
            }

            if ($request->result !== 'success') {
                $order->update(['status' => 'failed']);
                $order->ticketType()->decrement('quantity_sold', $order->quantity);

                return null;
            }

            $order->update([
                'status' => 'paid',
                'payment_method' => 'DEMO',
                'paid_at' => now(),
            ]);

            // Uniquement des écritures rapides ici : les lignes de billets et le
            // crédit du portefeuille. Aucun rendu PDF, donc plus aucun risque que
            // la transaction soit annulée par un dépassement de délai — c'était la
            // cause des commandes bloquées en « attente » et des portefeuilles
            // jamais crédités.
            $this->ticketService->createMissingTicketRows($order);

            // La part de l'artiste (montant encaissé moins la commission
            // plateforme) rejoint son portefeuille. L'opération est idempotente.
            $this->walletService->creditForOrder($order);

            return $order->id;
        });

        // Hors transaction : la fabrication des QR/PDF et l'email partent en file
        // d'attente. Un worker absent ne bloque plus la vente.
        if ($paidOrderId) {
            GenerateOrderTickets::dispatch($paidOrderId);
        }

        return response()->json(['message' => 'ok']);
    }

    protected function confirmPayment(string $transactionId): void
    {
        $paidOrderId = DB::transaction(function () use ($transactionId) {
            $order = Order::where('order_ref', $transactionId)->lockForUpdate()->first();

            if (! $order || $order->status !== 'pending') {
                return null;
            }

            $status = $this->cinetPay->checkTransactionStatus($transactionId);
            $data = $status['data'] ?? [];

            if (($data['status'] ?? null) === 'ACCEPTED' && (int) ($data['amount'] ?? 0) === (int) $order->total_amount) {
                $order->update([
                    'status' => 'paid',
                    'payment_method' => $data['payment_method'] ?? null,
                    'paid_at' => now(),
                ]);

                $this->ticketService->createMissingTicketRows($order);
                $this->walletService->creditForOrder($order);

                return $order->id;
            }

            if (in_array($data['status'] ?? null, ['REFUSED', 'CANCELLED'], true)) {
                $order->update(['status' => 'failed']);
                $order->ticketType()->decrement('quantity_sold', $order->quantity);
            }

            return null;
        });

        if ($paidOrderId) {
            GenerateOrderTickets::dispatch($paidOrderId);
        }
    }
}
