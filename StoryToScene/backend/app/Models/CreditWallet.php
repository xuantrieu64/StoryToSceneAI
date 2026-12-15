<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class CreditWallet extends Model
{
    use HasFactory;

    protected $table = 'credit_wallets';

    protected $fillable = [
        'user_id',
        'plan_credits',
        'held_plan_credits',
        'usable_credits',
        'held_credits',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'plan_credits' => 'integer',
            'held_plan_credits' => 'integer',
            'usable_credits' => 'integer',
            'held_credits' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function availableCredits(): int
    {
        return (int) $this->plan_credits + (int) $this->usable_credits;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(CreditReservation::class, 'wallet_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class, 'wallet_id');
    }

}
