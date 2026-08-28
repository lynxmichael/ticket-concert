<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEventRequest;
use App\Models\Event;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function index(Request $request)
    {
        $events = Event::visibleTo($request->user())
            ->withCount(['orders as paid_orders_count' => fn ($q) => $q->where('status', 'paid')])
            ->with(['ticketTypes', 'owner:id,name,stage_name'])
            ->latest()
            ->get();

        return response()->json($events);
    }

    public function store(StoreEventRequest $request)
    {
        $data = $request->validated();

        // Un artiste ne peut créer que ses propres événements : on force le
        // propriétaire à son identifiant, quoi qu'envoie le client.
        $data['user_id'] = $request->user()->isSuperAdmin()
            ? ($data['user_id'] ?? null)
            : $request->user()->id;

        $event = Event::create($data);

        return response()->json($event->load('ticketTypes', 'owner:id,name,stage_name'), 201);
    }

    public function show(Request $request, Event $event)
    {
        $this->authorizeEvent($request, $event);

        return response()->json($event->load('ticketTypes', 'owner:id,name,stage_name'));
    }

    public function update(StoreEventRequest $request, Event $event)
    {
        $this->authorizeEvent($request, $event);

        $data = $request->validated();

        if (! $request->user()->isSuperAdmin()) {
            // Seul le superadmin peut transférer un événement à un autre artiste.
            unset($data['user_id']);
        }

        $event->update($data);

        return response()->json($event->fresh()->load('ticketTypes', 'owner:id,name,stage_name'));
    }

    public function destroy(Request $request, Event $event)
    {
        $this->authorizeEvent($request, $event);

        // On refuse la suppression dès qu'il existe une vente payée : sinon les
        // billets déjà émis deviendraient inscannables et l'historique du
        // portefeuille pointerait vers un événement disparu.
        $paidOrders = $event->orders()->where('status', 'paid')->count();

        abort_if(
            $paidOrders > 0,
            422,
            "Impossible de supprimer un événement ayant déjà {$paidOrders} commande(s) payée(s). Passez-le en « Annulé »."
        );

        $event->delete();

        return response()->json(['message' => 'Événement supprimé.']);
    }

    /**
     * Un artiste ne peut manipuler que ses propres événements.
     */
    protected function authorizeEvent(Request $request, Event $event): void
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return;
        }

        abort_unless($event->user_id === $user->id, 403, "Cet événement ne vous appartient pas.");
    }
}
