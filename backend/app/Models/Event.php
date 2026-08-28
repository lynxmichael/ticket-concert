<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'title', 'artist', 'slug', 'description', 'venue', 'address',
        'event_date', 'image_path', 'status',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'datetime',
        ];
    }

    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function tickets(): HasManyThrough
    {
        return $this->hasManyThrough(Ticket::class, Order::class);
    }

    /**
     * L'artiste propriétaire de l'événement (compte utilisateur).
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Restreint la requête aux événements que l'utilisateur a le droit de voir :
     * un superadmin voit tout, un artiste ne voit que les siens.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where('user_id', $user->id);
    }

    /**
     * Nom affiché de l'artiste : le nom de scène du compte propriétaire,
     * sinon le champ libre 'artist', sinon le titre de l'événement.
     */
    public function artistName(): string
    {
        return $this->relationLoaded('owner') && $this->owner
            ? $this->owner->displayName()
            : ($this->artist ?: $this->title);
    }

    /**
     * Le binding public se fait par slug ; les routes du back-office
     * déclarent explicitement {event:id} pour travailler avec les identifiants.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
