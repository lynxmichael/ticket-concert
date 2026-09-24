<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    public const ROLE_SUPERADMIN = 'superadmin';
    public const ROLE_ARTIST = 'artist';
    public const ROLE_STAFF = 'staff';

    protected $fillable = [
        'name', 'stage_name', 'email', 'phone', 'password',
        'role', 'parent_user_id', 'is_active', 'commission_rate', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'commission_rate' => 'integer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class);
    }

    /**
     * L'artiste qui a créé ce compte, pour un agent de contrôle.
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_user_id');
    }

    /**
     * Les agents de contrôle créés par cet artiste.
     */
    public function agents(): HasMany
    {
        return $this->hasMany(User::class, 'parent_user_id')->where('role', self::ROLE_STAFF);
    }

    /**
     * Billets scannés par ce compte — sert à afficher l'activité d'un agent.
     */
    public function checkins(): HasMany
    {
        return $this->hasMany(Ticket::class, 'checked_in_by');
    }

    /**
     * Récupère le portefeuille, en le créant à la volée si besoin.
     * Évite d'avoir à traiter le cas « wallet null » partout dans le code.
     */
    public function walletOrCreate(): Wallet
    {
        return $this->wallet()->firstOrCreate([], [
            'balance' => 0,
            'pending_balance' => 0,
            'total_earned' => 0,
            'total_withdrawn' => 0,
            'currency' => 'XOF',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Rôles et périmètre
    |--------------------------------------------------------------------------
    */

    public function isSuperAdmin(): bool
    {
        // 'admin' est conservé par compatibilité avec les comptes créés avant la refonte.
        return in_array($this->role, [self::ROLE_SUPERADMIN, 'admin'], true);
    }

    public function isArtist(): bool
    {
        return $this->role === self::ROLE_ARTIST;
    }

    public function isStaff(): bool
    {
        return $this->role === self::ROLE_STAFF;
    }

    /**
     * Conservé pour compatibilité : le superadmin reste « l'admin » du système.
     */
    public function isAdmin(): bool
    {
        return $this->isSuperAdmin();
    }

    public function hasRole(string ...$roles): bool
    {
        foreach ($roles as $role) {
            if ($role === self::ROLE_SUPERADMIN && $this->isSuperAdmin()) {
                return true;
            }

            if ($this->role === $role) {
                return true;
            }
        }

        return false;
    }

    /**
     * Identifiant de l'artiste sur le périmètre duquel ce compte agit.
     *
     * C'est LA méthode qui décide qui peut scanner quoi :
     *   superadmin → null   : aucune restriction
     *   artiste    → son id : ses propres événements
     *   agent      → l'id de l'artiste qui l'a créé
     *   agent orphelin (artiste supprimé) → 0, qui ne correspond à aucun
     *     événement : refus par défaut plutôt qu'accès à tout.
     *
     * Le 0 est délibéré. Renvoyer null pour un agent sans rattachement lui
     * aurait donné les droits du superadmin — c'est exactement le type
     * d'inversion silencieuse qu'on veut éviter sur un contrôle d'accès.
     */
    public function artistScopeId(): ?int
    {
        if ($this->isSuperAdmin()) {
            return null;
        }

        if ($this->isStaff()) {
            return $this->parent_user_id ?? 0;
        }

        return $this->id;
    }

    public function displayName(): string
    {
        return $this->stage_name ?: $this->name;
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeArtists(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_ARTIST);
    }

    public function scopeStaff(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_STAFF);
    }
}
