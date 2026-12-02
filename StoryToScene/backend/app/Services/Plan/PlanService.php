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
                'max_ai_chats_per_cycle',
                'daily_std_images_limit',
                'daily_prem_images_limit',
                'monthly_voice_chars_limit',
                'is_active',
                'created_at',
            ])
            ->where('is_active', true)
            ->orderBy('price_vnd')
            ->orderBy('id')
            ->get();
    }
}
