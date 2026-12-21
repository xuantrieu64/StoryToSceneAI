<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserSubscription extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_UNDERPAID = 'underpaid';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_MANUAL_REVIEW = 'manual_review';

    public const STATUS_REFUNDED = 'refunded';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PAID,
        self::STATUS_EXPIRED,
        self::STATUS_UNDERPAID,
        self::STATUS_CANCELLED,
        self::STATUS_MANUAL_REVIEW,
        self::STATUS_REFUNDED,
    ];

    protected $table = 'user_subscriptions';

    protected $fillable = [
        'order_code',
        'user_id',
        'plan_id',
        'amount_paid',
        'received_amount',
        'payment_method',
        'payment_status',
        'expires_at',
        'transaction_code',
        'gateway_payload_json',
        'start_date',
        'end_date',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'plan_id' => 'integer',
            'amount_paid' => 'decimal:2',
            'received_amount' => 'decimal:2',
            'gateway_payload_json' => 'array',
            'expires_at' => 'datetime',
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(SubscriptionTransaction::class, 'user_subscription_id');
    }

    public function webhookLogs(): HasMany
    {
        return $this->hasMany(PaymentWebhookLog::class, 'user_subscription_id');
    }
}
