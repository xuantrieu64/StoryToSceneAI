<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'chapter_id' => (string) $this->chapter_id,
            'event_order' => (int) $this->event_order,
            'description' => $this->description,
            'location_setting' => $this->location_setting,
            'characters' => $this->characters_json ?? [],
            'hook_level' => $this->hook_level,
            'hook_note' => $this->hook_note,
            'pacing' => $this->pacing,
            'estimated_seconds' => $this->estimated_seconds !== null ? (int) $this->estimated_seconds : null,
            'tags' => $this->tags_json ?? [],
            'cinematic_meta' => $this->cinematic_meta_json,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
