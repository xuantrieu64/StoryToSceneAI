<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'price_vnd' => $this->price_vnd,
            'duration_days' => $this->duration_days,
            'max_active_projects' => $this->max_active_projects,
            'max_story_words' => $this->max_story_words,
            'max_ai_chats_per_cycle' => $this->max_ai_chats_per_cycle,
            'daily_std_images_limit' => $this->daily_std_images_limit,
            'daily_prem_images_limit' => $this->daily_prem_images_limit,
            'max_script_chars' => $this->max_script_chars,
            'voice_chars_per_cycle' => $this->voice_chars_per_cycle,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
