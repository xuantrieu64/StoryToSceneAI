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

    public const UPDATED_AT = null;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'wallet_id',
        'shot_video_id',
        'held_amount',
        'status',
        'expires_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'wallet_id' => 'integer',
            'shot_video_id' => 'integer',
            'held_amount' => 'integer',
            'expires_at' => 'datetime',
            'finished_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(CreditWallet::class, 'wallet_id');
    }

}
