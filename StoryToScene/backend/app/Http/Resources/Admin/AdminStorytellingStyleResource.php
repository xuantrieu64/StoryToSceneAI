<?php

namespace App\Http\Resources\Admin;

use App\Models\StorytellingStyle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StorytellingStyle */
class AdminStorytellingStyleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'image_url' => $this->image_url,
            'description' => $this->description,
            'narration_prompt' => (string) $this->narration_prompt,
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'projects_count' => $this->whenCounted('projects', fn () => (int) $this->projects_count),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
