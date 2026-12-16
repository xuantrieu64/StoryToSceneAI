<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class UserQuota extends Model
{
    use HasFactory;

    protected $table = 'user_quotas';

    public const CREATED_AT = null;

    protected $fillable = [
        'user_id',
        'current_plan_id',
        'cycle_start_date',
        'cycle_end_date',
        'used_ai_chats',
        'used_voice_chars',
        'used_std_images_today',
        'used_prem_images_today',
        'last_daily_reset',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'current_plan_id' => 'integer',
            'used_ai_chats' => 'integer',
            'used_voice_chars' => 'integer',
            'used_std_images_today' => 'integer',
            'used_prem_images_today' => 'integer',
            'cycle_start_date' => 'date',
            'cycle_end_date' => 'date',
            'last_daily_reset' => 'date',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function currentPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'current_plan_id');
    }

}
