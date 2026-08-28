<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Statistiques du tableau de bord, automatiquement restreintes au périmètre
     * de l'utilisateur : le superadmin voit l'ensemble de la plateforme,
     * l'artiste uniquement ses propres événements.
     */
    public function stats(Request $request)
    {
        $user = $request->user();

        $events = Event::visibleTo($user);
        $eventIds = (clone $events)->pluck('id');

        $paidOrders = Order::whereIn('event_id', $eventIds)->where('status', 'paid');

        $tickets = Ticket::whereHas('order', fn ($q) => $q
            ->whereIn('event_id', $eventIds)
            ->where('status', 'paid'));

        $stats = [
            'scope' => $user->isSuperAdmin() ? 'plateforme' : 'artiste',
            'total_events' => (clone $events)->count(),
            'published_events' => (clone $events)->where('status', 'published')->count(),
            'tickets_sold' => (clone $tickets)->count(),
            'tickets_checked_in' => (clone $tickets)->where('tickets.status', 'used')->count(),
            'revenue' => (int) (clone $paidOrders)->sum('total_amount'),
            'orders_pending' => Order::whereIn('event_id', $eventIds)->where('status', 'pending')->count(),
            'recent_orders' => Order::with('event:id,title')
                ->whereIn('event_id', $eventIds)
                ->where('status', 'paid')
                ->latest('paid_at')
                ->take(10)
                ->get(['id', 'order_ref', 'event_id', 'buyer_name', 'total_amount', 'quantity', 'paid_at']),
            'sales_by_event' => Order::selectRaw('event_id, COUNT(*) as orders, SUM(quantity) as tickets, SUM(total_amount) as revenue')
                ->whereIn('event_id', $eventIds)
                ->where('status', 'paid')
                ->groupBy('event_id')
                ->with('event:id,title')
                ->get()
                ->map(fn ($row) => [
                    'event_id' => $row->event_id,
                    'event' => $row->event?->title,
                    'orders' => (int) $row->orders,
                    'tickets' => (int) $row->tickets,
                    'revenue' => (int) $row->revenue,
                ]),
        ];

        if ($user->isArtist()) {
            $wallet = $user->walletOrCreate();

            $stats['wallet'] = [
                'balance' => $wallet->balance,
                'pending_balance' => $wallet->pending_balance,
                'total_earned' => $wallet->total_earned,
                'total_withdrawn' => $wallet->total_withdrawn,
                'currency' => $wallet->currency,
                'commission_rate' => (int) $user->commission_rate,
            ];
        }

        return response()->json($stats);
    }
}
