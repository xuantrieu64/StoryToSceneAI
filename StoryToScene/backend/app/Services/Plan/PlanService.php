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
        $cached = Cache::get(self::ACTIVE_PLANS_CACHE_KEY);
        if ($cached !== null && ! is_array($cached)) {
            Cache::forget(self::ACTIVE_PLANS_CACHE_KEY);
            $cached = null;
        }

        if (! is_array($cached)) {
            $cached = Cache::remember(
                self::ACTIVE_PLANS_CACHE_KEY,
                now()->addMinutes(30),
                static fn (): array => Plan::query()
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
                    ->map(static fn (Plan $plan): array => $plan->getAttributes())
                    ->all()
            );
        }

        return Plan::hydrate($cached);
    }

    public function clearCache(): void
    {
        Cache::forget(self::ACTIVE_PLANS_CACHE_KEY);
    }
}
