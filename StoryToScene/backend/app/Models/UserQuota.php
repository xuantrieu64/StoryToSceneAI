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
        'used_ai_chats_monthly',
        'used_std_images_today',
        'used_prem_images_today',
        'used_voice_chars_monthly',
        'last_daily_reset',
        'last_monthly_reset',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'current_plan_id' => 'integer',
            'used_ai_chats_monthly' => 'integer',
            'used_std_images_today' => 'integer',
            'used_prem_images_today' => 'integer',
            'used_voice_chars_monthly' => 'integer',
            'last_daily_reset' => 'date',
            'last_monthly_reset' => 'date',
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
