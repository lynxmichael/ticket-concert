<?php

namespace App\Models;

use App\Services\PayoutMethods;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Withdrawal extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PAID = 'paid';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'reference', 'user_id', 'wallet_id', 'amount', 'method',
        'account_name', 'account_number', 'details', 'status', 'note',
        'processed_by', 'processed_at',
    ];

    protected $appends = ['method_label', 'method_group'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'details' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Libellé lisible du moyen de versement, y compris pour les anciennes
     * valeurs génériques ('mobile_money') encore présentes dans l'historique.
     */
    public function getMethodLabelAttribute(): string
    {
        return app(PayoutMethods::class)->label($this->method);
    }

    public function getMethodGroupAttribute(): string
    {
        return config("payouts.methods.{$this->method}.group", 'mobile_money');
    }
}
