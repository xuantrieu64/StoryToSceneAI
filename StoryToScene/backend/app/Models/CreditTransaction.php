<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditTransaction extends Model
{
    use HasFactory;

    protected $table = 'credit_transactions';

    public const UPDATED_AT = null;

    protected $fillable = [
        'wallet_id',
        'credit_purchase_id',
        'reservation_id',
        'type',
        'task_type',
        'provider_cost_vnd',
        'plan_credits_change',
        'held_plan_credits_change',
        'plan_credits_after',
        'held_plan_credits_after',
        'usable_credits_change',
        'held_credits_change',
        'usable_credits_after',
        'held_credits_after',
        'unique_key',
    ];

    protected function casts(): array
    {
        return [
            'wallet_id' => 'integer',
            'credit_purchase_id' => 'integer',
            'reservation_id' => 'string',
            'task_type' => 'string',
            'provider_cost_vnd' => 'decimal:2',
            'plan_credits_change' => 'integer',
            'held_plan_credits_change' => 'integer',
            'plan_credits_after' => 'integer',
            'held_plan_credits_after' => 'integer',
            'usable_credits_change' => 'integer',
            'held_credits_change' => 'integer',
            'usable_credits_after' => 'integer',
            'held_credits_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(CreditWallet::class, 'wallet_id');
    }

    public function creditPurchase(): BelongsTo
    {
        return $this->belongsTo(CreditPurchase::class, 'credit_purchase_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(CreditReservation::class, 'reservation_id');
    }
}
