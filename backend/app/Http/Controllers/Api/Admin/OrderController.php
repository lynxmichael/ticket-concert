<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\TicketService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /**
     * La liste ne répare plus rien elle-même.
     *
     * Auparavant, chaque affichage de cette page relançait la génération complète
     * (QR + PDF) de TOUTES les commandes payées incomplètes, en synchrone. Avec un
     * rendu dompdf de plusieurs secondes par billet, la requête dépassait le délai
     * et le back-office semblait figé — sans jamais rien réparer, puisque la
     * transaction était annulée à chaque fois.
     *
     * On expose désormais `tickets_count` et le frontend peut proposer un bouton
     * de réparation explicite (voir show()).
     */
    public function index(Request $request)
    {
        $query = Order::visibleTo($request->user())
            ->with('event:id,title,user_id', 'ticketType:id,name,color')
            ->withCount('tickets');

        if ($request->filled('event_id')) {
            $query->where('event_id', $request->event_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = '%'.$request->search.'%';
            $query->where(fn ($q) => $q
                ->where('order_ref', 'like', $search)
                ->orWhere('buyer_name', 'like', $search)
                ->orWhere('buyer_email', 'like', $search)
                ->orWhere('buyer_phone', 'like', $search));
        }

        return response()->json($query->latest()->paginate(20));
    }

    /**
     * Détail d'une commande avec ses billets : utile pour retrouver un code
     * quand un client a perdu son email.
     *
     * Si des billets manquent, on crée immédiatement les lignes (instantané, donc
     * les codes sont scannables tout de suite) et on délègue la fabrication des
     * fichiers à la file d'attente.
     */
    public function show(Request $request, Order $order, TicketService $ticketService)
    {
        $user = $request->user();

        $order->load('event:id,title,user_id', 'ticketType:id,name,color', 'tickets:id,order_id,code,status,used_at');

        abort_unless(
            $user->isSuperAdmin() || $user->isStaff() || $order->event->user_id === $user->id,
            403,
            "Cette commande ne concerne pas vos événements."
        );

        if ($order->status === 'paid' && $order->tickets->count() < $order->quantity) {
            $ticketService->repairMissingTicketsForOrder($order);
            $order->load('tickets:id,order_id,code,status,used_at');
        }

        return response()->json($order);
    }
}
