<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Models\Order;
use App\Models\TicketType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    /**
     * Infos minimales d'une commande, utilisées notamment par le simulateur de paiement.
     */
    public function show(Order $order)
    {
        $order->load('event:id,title', 'ticketType:id,name');

        return response()->json([
            'order_ref' => $order->order_ref,
            'status' => $order->status,
            'quantity' => $order->quantity,
            'total_amount' => $order->total_amount,
            'currency' => $order->currency,
            'buyer_name' => $order->buyer_name,
            'event' => $order->event->title,
            'ticket_type' => $order->ticketType->name,
        ]);
    }

    public function store(StoreOrderRequest $request)
    {
        return DB::transaction(function () use ($request) {
            $ticketType = TicketType::with('event')
                ->lockForUpdate()
                ->findOrFail($request->ticket_type_id);

            abort_unless($ticketType->event->status === 'published', 422, 'Événement indisponible.');

            $available = $ticketType->quantity_total - $ticketType->quantity_sold;
            if ($request->quantity > $available) {
                return response()->json([
                    'message' => $available > 0
                        ? "Seulement {$available} billet(s) disponible(s) pour ce type."
                        : 'Ce type de billet est épuisé.',
                ], 422);
            }

            $order = Order::create([
                'order_ref' => 'ORD-'.strtoupper(Str::random(12)),
                'event_id' => $ticketType->event_id,
                'ticket_type_id' => $ticketType->id,
                'quantity' => $request->quantity,
                'buyer_name' => $request->buyer_name,
                'buyer_email' => $request->buyer_email,
                'buyer_phone' => $request->buyer_phone,
                'total_amount' => $ticketType->price * $request->quantity,
                'currency' => 'XOF',
                'status' => 'pending',
            ]);

            // On réserve le stock immédiatement pour éviter la survente.
            // Un job planifié (orders:release-expired) libère le stock si le paiement n'aboutit pas.
            $ticketType->increment('quantity_sold', $request->quantity);

            return response()->json($order->load('event', 'ticketType'), 201);
        });
    }
}
