<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentWebhookLog extends Model
{
    use HasFactory;

    protected $table = 'payment_webhook_logs';

    protected $fillable = [
        'provider',
        'transaction_code',
        'order_code',
        'user_subscription_id',
        'transfer_type',
        'receiving_account',
        'amount',
        'status',
        'ip_address',
        'payload_json',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'user_subscription_id' => 'integer',
            'amount' => 'decimal:2',
            'payload_json' => 'array',
            'processed_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(UserSubscription::class, 'user_subscription_id');
    }
}
