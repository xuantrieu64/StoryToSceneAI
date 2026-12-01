<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasFactory;

    protected $table = 'plans';

    public const UPDATED_AT = null;

    protected $fillable = [
        'code',
        'name',
        'price_vnd',
        'duration_days',
        'max_active_projects',
        'max_story_words',
        'max_ai_chats_per_cycle',
        'daily_std_images_limit',
        'daily_prem_images_limit',
        'monthly_voice_chars_limit',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_vnd' => 'decimal:2',
            'duration_days' => 'integer',
            'max_active_projects' => 'integer',
            'max_story_words' => 'integer',
            'max_ai_chats_per_cycle' => 'integer',
            'daily_std_images_limit' => 'integer',
            'daily_prem_images_limit' => 'integer',
            'monthly_voice_chars_limit' => 'integer',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function userSubscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class, 'plan_id');
    }

    public function userQuotas(): HasMany
    {
        return $this->hasMany(UserQuota::class, 'current_plan_id');
    }

}
