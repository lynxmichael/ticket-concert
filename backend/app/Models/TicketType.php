<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketType extends Model
{
    protected $fillable = ['event_id', 'name', 'price', 'color', 'quantity_total', 'quantity_sold'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function getAvailableAttribute(): int
    {
        return max(0, $this->quantity_total - $this->quantity_sold);
    }
}
