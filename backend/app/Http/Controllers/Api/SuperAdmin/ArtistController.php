<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ArtistController extends Controller
{
    public function __construct(protected WalletService $wallets)
    {
    }

    /**
     * Liste des artistes avec leur solde et leur volume de billets :
     * c'est la vue « qui a vendu quoi, qui doit être payé ».
     */
    public function index(Request $request)
    {
        $artists = User::artists()
            ->with('wallet')
            ->withCount('events')
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = '%'.$request->search.'%';
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', $search)
                    ->orWhere('stage_name', 'like', $search)
                    ->orWhere('email', 'like', $search));
            })
            ->orderBy('name')
            ->get();

        $stats = $this->salesStatsByArtist();

        return response()->json(
            $artists->map(fn (User $artist) => $this->serialize($artist, $stats[$artist->id] ?? null))
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'stage_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
            'commission_rate' => ['required', 'integer', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $artist = DB::transaction(function () use ($data) {
            $artist = User::create([
                ...$data,
                'role' => User::ROLE_ARTIST,
                'is_active' => $data['is_active'] ?? true,
            ]);

            // Chaque artiste dispose de son portefeuille dès la création.
            $artist->walletOrCreate();

            return $artist;
        });

        return response()->json($this->serialize($artist->fresh()->load('wallet')), 201);
    }

    public function show(User $artist)
    {
        $this->ensureArtist($artist);

        $artist->load('wallet');
        $stats = $this->salesStatsByArtist($artist->id)[$artist->id] ?? null;

        $payload = $this->serialize($artist, $stats);

        $payload['events'] = Event::where('user_id', $artist->id)
            ->withCount(['orders as paid_orders_count' => fn ($q) => $q->where('status', 'paid')])
            ->latest()
            ->get(['id', 'title', 'slug', 'event_date', 'status', 'venue']);

        $payload['recent_transactions'] = $artist->wallet
            ? $artist->wallet->transactions()->take(15)->get()
            : [];

        $payload['history'] = $artist->wallet
            ? $this->wallets->dailyHistory($artist->wallet, 30)
            : [];

        return response()->json($payload);
    }

    public function update(Request $request, User $artist)
    {
        $this->ensureArtist($artist);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'stage_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($artist->id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
            'commission_rate' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $artist->update($data);

        // La suspension coupe l'accès immédiatement, jetons compris.
        if (array_key_exists('is_active', $data) && ! $data['is_active']) {
            $artist->tokens()->delete();
        }

        return response()->json($this->serialize($artist->fresh()->load('wallet')));
    }

    /**
     * On ne supprime pas un artiste ayant un historique financier : ses ventes et
     * ses mouvements de solde doivent rester traçables. On le désactive à la place.
     */
    public function destroy(User $artist)
    {
        $this->ensureArtist($artist);

        $hasHistory = $artist->events()->exists()
            || ($artist->wallet && $artist->wallet->transactions()->exists());

        if ($hasHistory) {
            $artist->update(['is_active' => false]);
            $artist->tokens()->delete();

            return response()->json([
                'message' => 'Cet artiste a un historique de ventes : son compte a été suspendu au lieu d\'être supprimé.',
                'suspended' => true,
            ]);
        }

        $artist->delete();

        return response()->json(['message' => 'Compte artiste supprimé.']);
    }

    /**
     * Régularisation manuelle du solde (prime, correction d'erreur, avance).
     */
    public function adjustWallet(Request $request, User $artist)
    {
        $this->ensureArtist($artist);

        $data = $request->validate([
            'amount' => ['required', 'integer', 'not_in:0'],
            'description' => ['required', 'string', 'max:255'],
        ]);

        $transaction = $this->wallets->adjust(
            $artist,
            (int) $data['amount'],
            $data['description'],
            $request->user()
        );

        return response()->json($transaction, 201);
    }

    protected function ensureArtist(User $artist): void
    {
        abort_unless($artist->isArtist(), 404, 'Compte artiste introuvable.');
    }

    /**
     * Agrégat des ventes payées par artiste, en une seule requête.
     *
     * @return array<int, array{tickets_sold:int, tickets_used:int, gross_revenue:int, orders:int}>
     */
    protected function salesStatsByArtist(?int $onlyArtistId = null): array
    {
        $revenue = Order::query()
            ->join('events', 'events.id', '=', 'orders.event_id')
            ->where('orders.status', 'paid')
            ->whereNotNull('events.user_id')
            ->when($onlyArtistId, fn ($q) => $q->where('events.user_id', $onlyArtistId))
            ->groupBy('events.user_id')
            ->selectRaw('events.user_id as artist_id, COUNT(*) as orders, SUM(orders.total_amount) as gross_revenue')
            ->get()
            ->keyBy('artist_id');

        $ticketRows = Ticket::query()
            ->join('orders', 'orders.id', '=', 'tickets.order_id')
            ->join('events', 'events.id', '=', 'orders.event_id')
            ->where('orders.status', 'paid')
            ->whereNotNull('events.user_id')
            ->when($onlyArtistId, fn ($q) => $q->where('events.user_id', $onlyArtistId))
            ->groupBy('events.user_id')
            ->selectRaw("events.user_id as artist_id, COUNT(*) as tickets_sold, SUM(CASE WHEN tickets.status = 'used' THEN 1 ELSE 0 END) as tickets_used")
            ->get()
            ->keyBy('artist_id');

        $stats = [];

        foreach ($revenue as $artistId => $row) {
            $stats[$artistId] = [
                'orders' => (int) $row->orders,
                'gross_revenue' => (int) $row->gross_revenue,
                'tickets_sold' => (int) ($ticketRows[$artistId]->tickets_sold ?? 0),
                'tickets_used' => (int) ($ticketRows[$artistId]->tickets_used ?? 0),
            ];
        }

        return $stats;
    }

    protected function serialize(User $artist, ?array $stats = null): array
    {
        $wallet = $artist->wallet;

        return [
            'id' => $artist->id,
            'name' => $artist->name,
            'stage_name' => $artist->stage_name,
            'display_name' => $artist->displayName(),
            'email' => $artist->email,
            'phone' => $artist->phone,
            'is_active' => (bool) $artist->is_active,
            'commission_rate' => (int) $artist->commission_rate,
            'events_count' => $artist->events_count ?? $artist->events()->count(),
            'last_login_at' => $artist->last_login_at,
            'created_at' => $artist->created_at,
            'wallet' => [
                'balance' => $wallet->balance ?? 0,
                'pending_balance' => $wallet->pending_balance ?? 0,
                'total_earned' => $wallet->total_earned ?? 0,
                'total_withdrawn' => $wallet->total_withdrawn ?? 0,
                'currency' => $wallet->currency ?? 'XOF',
            ],
            'sales' => $stats ?? [
                'orders' => 0,
                'gross_revenue' => 0,
                'tickets_sold' => 0,
                'tickets_used' => 0,
            ],
        ];
    }
}
