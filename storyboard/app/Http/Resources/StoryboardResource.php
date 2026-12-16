<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoryboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'episode_id' => (string) $this->episode_id,
            'script_version_id' => (string) $this->script_version_id,
            'total_scenes' => (int) $this->total_scenes,
            'total_shots' => (int) $this->total_shots,
            'total_duration_seconds' => (float) $this->total_duration_seconds,
            'director_plan_json' => $this->director_plan_json ?? [],
            'generated_at' => $this->generated_at?->toIso8601String(),
            'shots' => ShotResource::collection($this->whenLoaded('shots')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
