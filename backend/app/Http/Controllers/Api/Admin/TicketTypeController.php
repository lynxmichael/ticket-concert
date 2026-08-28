<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketTypeRequest;
use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Http\Request;

class TicketTypeController extends Controller
{
    public function index(Request $request, Event $event)
    {
        $this->authorizeEvent($request, $event);

        return response()->json($event->ticketTypes()->orderBy('price')->get());
    }

    public function store(StoreTicketTypeRequest $request, Event $event)
    {
        $this->authorizeEvent($request, $event);

        $ticketType = $event->ticketTypes()->create($request->validated());

        return response()->json($ticketType, 201);
    }

    public function update(StoreTicketTypeRequest $request, Event $event, TicketType $ticketType)
    {
        $this->authorizeEvent($request, $event);
        abort_unless($ticketType->event_id === $event->id, 404);

        $data = $request->validated();

        // On ne peut pas réduire le quota sous le nombre de billets déjà vendus.
        if (isset($data['quantity_total']) && $data['quantity_total'] < $ticketType->quantity_sold) {
            abort(422, "Le quota ne peut pas être inférieur aux {$ticketType->quantity_sold} billet(s) déjà vendu(s).");
        }

        $ticketType->update($data);

        return response()->json($ticketType->fresh());
    }

    public function destroy(Request $request, Event $event, TicketType $ticketType)
    {
        $this->authorizeEvent($request, $event);
        abort_unless($ticketType->event_id === $event->id, 404);

        abort_if($ticketType->quantity_sold > 0, 422, 'Impossible de supprimer une catégorie ayant déjà des ventes.');

        $ticketType->delete();

        return response()->json(['message' => 'Catégorie supprimée.']);
    }

    protected function authorizeEvent(Request $request, Event $event): void
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return;
        }

        abort_unless($event->user_id === $user->id, 403, "Cet événement ne vous appartient pas.");
    }
}
