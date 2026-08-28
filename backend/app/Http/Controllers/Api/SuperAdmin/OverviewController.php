<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
use Illuminate\Http\Request;

class OverviewController extends Controller
{
    /**
     * Photographie de la plateforme : ce que le superadmin voit en arrivant.
     */
    public function index(Request $request)
    {
        $days = max(7, min((int) $request->integer('days', 30), 180));
        $since = now()->subDays($days - 1)->startOfDay();

        $paid = Order::where('status', 'paid');

        $grossRevenue = (int) (clone $paid)->sum('total_amount');
        $artistEarnings = (int) WalletTransaction::where('type', WalletTransaction::TYPE_SALE)->sum('amount');

        return response()->json([
            'artists' => [
                'total' => User::artists()->count(),
                'active' => User::artists()->where('is_active', true)->count(),
            ],
            'events' => [
                'total' => Event::count(),
                'published' => Event::where('status', 'published')->count(),
                'upcoming' => Event::where('status', 'published')->where('event_date', '>=', now())->count(),
            ],
            'tickets' => [
                'sold' => Ticket::whereHas('order', fn ($q) => $q->where('status', 'paid'))->count(),
                'checked_in' => Ticket::where('status', 'used')->count(),
            ],
            'money' => [
                'gross_revenue' => $grossRevenue,
                'artist_earnings' => $artistEarnings,
                // Ce que la plateforme conserve : brut encaissé moins la part des artistes.
                'platform_commission' => $grossRevenue - $artistEarnings,
                'wallets_balance' => (int) Wallet::sum('balance'),
                'wallets_pending' => (int) Wallet::sum('pending_balance'),
                'total_withdrawn' => (int) Wallet::sum('total_withdrawn'),
                'currency' => 'XOF',
            ],
            'withdrawals' => [
                'pending' => Withdrawal::where('status', Withdrawal::STATUS_PENDING)->count(),
                'approved' => Withdrawal::where('status', Withdrawal::STATUS_APPROVED)->count(),
                'pending_amount' => (int) Withdrawal::whereIn('status', [
                    Withdrawal::STATUS_PENDING, Withdrawal::STATUS_APPROVED,
                ])->sum('amount'),
            ],
            'sales_series' => $this->salesSeries($since, $days),
            'top_artists' => $this->topArtists(),
        ]);
    }

    /**
     * Évolution journalière du chiffre d'affaires encaissé.
     */
    protected function salesSeries(\Illuminate\Support\Carbon $since, int $days): array
    {
        $rows = Order::where('status', 'paid')
            ->where('paid_at', '>=', $since)
            ->selectRaw('DATE(paid_at) as day, SUM(total_amount) as revenue, SUM(quantity) as tickets')
            ->groupBy('day')
            ->pluck('revenue', 'day');

        $ticketsByDay = Order::where('status', 'paid')
            ->where('paid_at', '>=', $since)
            ->selectRaw('DATE(paid_at) as day, SUM(quantity) as tickets')
            ->groupBy('day')
            ->pluck('tickets', 'day');

        $series = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $since->copy()->addDays($i)->toDateString();
            $series[] = [
                'date' => $date,
                'revenue' => (int) ($rows[$date] ?? 0),
                'tickets' => (int) ($ticketsByDay[$date] ?? 0),
            ];
        }

        return $series;
    }

    protected function topArtists(int $limit = 10): array
    {
        return Order::query()
            ->join('events', 'events.id', '=', 'orders.event_id')
            ->join('users', 'users.id', '=', 'events.user_id')
            ->leftJoin('wallets', 'wallets.user_id', '=', 'users.id')
            ->where('orders.status', 'paid')
            ->groupBy('users.id', 'users.name', 'users.stage_name', 'wallets.balance')
            ->selectRaw('users.id, users.name, users.stage_name, wallets.balance as balance,
                         SUM(orders.total_amount) as gross_revenue, SUM(orders.quantity) as tickets')
            ->orderByDesc('gross_revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->stage_name ?: $row->name,
                'gross_revenue' => (int) $row->gross_revenue,
                'tickets' => (int) $row->tickets,
                'balance' => (int) ($row->balance ?? 0),
            ])
            ->all();
    }
}
