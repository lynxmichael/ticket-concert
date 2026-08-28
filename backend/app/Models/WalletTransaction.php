<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    public const TYPE_SALE = 'sale';
    public const TYPE_COMMISSION = 'commission';
    public const TYPE_WITHDRAWAL = 'withdrawal';
    public const TYPE_WITHDRAWAL_REFUND = 'withdrawal_refund';
    public const TYPE_REFUND = 'refund';
    public const TYPE_COMMISSION_REFUND = 'commission_refund';
    public const TYPE_ADJUSTMENT = 'adjustment';

    protected $fillable = [
        'wallet_id', 'type', 'direction', 'amount', 'balance_after',
        'order_id', 'withdrawal_id', 'created_by', 'description', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance_after' => 'integer',
            'meta' => 'array',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function withdrawal(): BelongsTo
    {
        return $this->belongsTo(Withdrawal::class);
    }

    /**
     * Montant signé, pratique pour tracer une courbe d'évolution côté frontend.
     */
    public function getSignedAmountAttribute(): int
    {
        return $this->direction === 'debit' ? -$this->amount : $this->amount;
    }
}
