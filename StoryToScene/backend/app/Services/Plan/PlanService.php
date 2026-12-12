<?php

namespace App\Services\Plan;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;

class PlanService
{
    /**
     * @return Collection<int, Plan>
     */
    public function getActivePlans(): Collection
    {
        return Plan::query()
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
            ->get();
    }
}
