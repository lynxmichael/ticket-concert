<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Event;

class EventController extends Controller
{
    public function index()
    {
        $events = Event::where('status', 'published')
            ->where('event_date', '>=', now()->subDay())
            ->with(['ticketTypes' => fn ($q) => $q->select('id', 'event_id', 'name', 'price', 'color', 'quantity_total', 'quantity_sold')])
            ->orderBy('event_date')
            ->get();

        return response()->json($events);
    }

    public function show(Event $event)
    {
        abort_unless($event->status === 'published', 404);

        $event->load('ticketTypes');

        return response()->json($event);
    }
}
