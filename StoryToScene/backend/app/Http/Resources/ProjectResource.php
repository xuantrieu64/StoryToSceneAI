<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_type' => $this->project_type,
            'title' => $this->title,
            'genre' => $this->genre,
            'visual_style_id' => $this->visual_style_id,
            'storytelling_style_id' => $this->storytelling_style_id,
            'target_language' => $this->target_language,
            'aspect_ratio' => $this->aspect_ratio,
            'original_story_text' => $this->original_story_text,
            'summary' => $this->summary,
            'word_count' => $this->word_count,
            'status' => $this->status,
            'visual_style' => $this->whenLoaded('visualStyle', fn () => [
                'id' => $this->visualStyle->id,
                'name' => $this->visualStyle->name,
                'sample_image_url' => $this->visualStyle->sample_image_url,
                'description' => $this->visualStyle->description,
            ]),
            'storytelling_style' => $this->whenLoaded('storytellingStyle', fn () => [
                'id' => $this->storytellingStyle->id,
                'name' => $this->storytellingStyle->name,
                'sample_image_url' => $this->storytellingStyle->sample_image_url,
                'description' => $this->storytellingStyle->description,
            ]),
            'context' => $this->whenLoaded('projectContext', function (): ?array {
                if ($this->projectContext === null) {
                    return null;
                }

                return [
                    'era' => $this->projectContext->era,
                    'people' => $this->projectContext->people,
                    'place' => $this->projectContext->place,
                    'costume' => $this->projectContext->costume,
                    'architecture' => $this->projectContext->architecture,
                    'signage_text' => $this->projectContext->signage_text,
                    'life_details' => $this->projectContext->life_details,
                    'negative_prompt' => $this->projectContext->negative_prompt,
                ];
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
