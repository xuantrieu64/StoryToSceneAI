<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'project_type'       => $this->project_type,
            'title'              => $this->title,
            'genre'              => $this->genre,
            'visual_style'       => new VisualStyleResource($this->whenLoaded('visualStyle')),
            'storytelling_style' => new StorytellingStyleResource($this->whenLoaded('storytellingStyle')),
            'target_language'    => $this->target_language,
            'aspect_ratio'       => $this->aspect_ratio,
            'summary'            => $this->summary,
            'status'             => $this->status,
            'context'            => new ProjectContextResource($this->whenLoaded('context')),
            'created_at'         => $this->created_at?->toIso8601String(),
            'updated_at'         => $this->updated_at?->toIso8601String(),
            'deleted_at'         => $this->deleted_at?->toIso8601String(),
        ];
    }
}