<?php

namespace App\Http\Resources\Admin;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Plan */
class AdminPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'code' => (string) $this->code,
            'name' => (string) $this->name,
            'price_vnd' => (float) $this->price_vnd,
            'duration_days' => (int) $this->duration_days,
            'max_active_projects' => (int) $this->max_active_projects,
            'max_story_words' => (int) $this->max_story_words,
            'max_script_chars' => (int) $this->max_script_chars,
            'daily_ai_chats_limit' => (int) $this->daily_ai_chats_limit,
            'daily_std_images_limit' => (int) $this->daily_std_images_limit,
            'daily_prem_images_limit' => (int) $this->daily_prem_images_limit,
            'voice_chars_per_cycle' => (int) $this->voice_chars_per_cycle,
            'included_video_credits' => (int) ($this->included_video_credits ?? 0),
            'is_active' => (bool) $this->is_active,
            'is_default_free' => $this->isFreeDefault(),
            'user_subscriptions_count' => $this->whenCounted('userSubscriptions', fn () => (int) $this->user_subscriptions_count),
            'user_quotas_count' => $this->whenCounted('userQuotas', fn () => (int) $this->user_quotas_count),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
