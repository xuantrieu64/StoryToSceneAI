<?php

namespace App\Services\Plan;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class PlanService
{
    public const ACTIVE_PLANS_CACHE_KEY = 'plans:active:v1';

    /**
     * @return Collection<int, Plan>
     */
    public function getActivePlans(): Collection
    {
        return Cache::remember(
            self::ACTIVE_PLANS_CACHE_KEY,
            now()->addMinutes(30),
            fn (): Collection => Plan::query()
                ->select([
                    'id',
                    'code',
                    'name',
                    'price_vnd',
                    'duration_days',
                    'max_active_projects',
                    'max_story_words',
                    'daily_ai_chats_limit',
                    'daily_std_images_limit',
                    'daily_prem_images_limit',
                    'max_script_chars',
                    'voice_chars_per_cycle',
                    'included_video_credits',
                    'is_active',
                    'created_at',
                    'updated_at',
                ])
                ->where('is_active', true)
                ->orderBy('price_vnd')
                ->orderBy('id')
                ->get()
        );
    }

    public function clearCache(): void
    {
        Cache::forget(self::ACTIVE_PLANS_CACHE_KEY);
    }
}
