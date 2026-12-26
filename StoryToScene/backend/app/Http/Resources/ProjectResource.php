<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_type' => $this->project_type,
            'title' => $this->title,
            'genre' => $this->genre,
            'visual_style' => new VisualStyleResource($this->whenLoaded('visualStyle')),
            'storytelling_style' => new StorytellingStyleResource($this->whenLoaded('storytellingStyle')),
            'target_language' => $this->target_language,
            'aspect_ratio' => $this->aspect_ratio,
            'summary' => $this->summary,
            'word_count' => (int) ($this->word_count ?? 0),
            'chapter_count' => isset($this->chapters_count) ? (int) $this->chapters_count : 0,
            'script_count' => isset($this->episodes_count) ? (int) $this->episodes_count : 0,
            'character_count' => isset($this->assets_count) ? (int) $this->assets_count : 0,
            'storyboard_count' => isset($this->storyboards_count) ? (int) $this->storyboards_count : 0,
            'script_assistant_started' => (bool) ($this->script_assistant_started ?? false),
            'total_shots_count' => (int) ($this->total_shots_count ?? 0),
            'frames_ready_count' => (int) ($this->frames_ready_count ?? 0),
            'voice_lines_count' => (int) ($this->voice_lines_count ?? 0),
            'voices_ready_count' => (int) ($this->voices_ready_count ?? 0),
            'videos_ready_count' => (int) ($this->videos_ready_count ?? 0),
            'final_exports_count' => (int) ($this->final_exports_count ?? 0),
            'status' => $this->status,
            'context' => new ProjectContextResource($this->whenLoaded('context')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
