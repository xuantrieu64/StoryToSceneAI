<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditPurchase extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_UNDERPAID = 'underpaid';

    public const STATUS_MANUAL_REVIEW = 'manual_review';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    protected $table = 'credit_purchases';

    protected $fillable = [
        'order_code',
        'user_id',
        'credit_package_id',
        'amount_paid',
        'received_amount',
        'payment_status',
        'payment_method',
        'transaction_code',
        'gateway_payload_json',
        'expires_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'credit_package_id' => 'integer',
            'amount_paid' => 'decimal:2',
            'received_amount' => 'decimal:2',
            'gateway_payload_json' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creditPackage(): BelongsTo
    {
        return $this->belongsTo(CreditPackage::class, 'credit_package_id');
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class, 'credit_purchase_id');
    }
}
