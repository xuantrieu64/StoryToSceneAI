<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class CreditReservation extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'credit_reservations';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'wallet_id',
        'ai_job_id',
        'held_amount',
        'held_plan_amount',
        'held_purchased_amount',
        'status',
        'expires_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'wallet_id' => 'integer',
            'held_amount' => 'integer',
            'held_plan_amount' => 'integer',
            'held_purchased_amount' => 'integer',
            'expires_at' => 'datetime',
            'finished_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(CreditWallet::class, 'wallet_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AiJob::class, 'ai_job_id');
    }

}
