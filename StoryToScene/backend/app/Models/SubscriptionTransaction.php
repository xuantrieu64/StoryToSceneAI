<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionTransaction extends Model
{
    use HasFactory;

    protected $table = 'subscription_transactions';

    protected $fillable = [
        'user_subscription_id',
        'transaction_code',
        'amount',
        'gateway_payload_json',
        'ip_address',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'user_subscription_id' => 'integer',
            'amount' => 'decimal:2',
            'gateway_payload_json' => 'array',
            'received_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(UserSubscription::class, 'user_subscription_id');
    }
}
