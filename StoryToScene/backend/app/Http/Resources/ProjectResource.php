<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'title'               => $this->title,
            'project_type'        => $this->project_type,
            'genre'               => $this->genre,
            'target_language'     => $this->target_language,
            'aspect_ratio'        => $this->aspect_ratio,
            'summary'             => $this->summary,
            'logline'             => $this->logline,
            'word_count'          => $this->word_count,
            'narrator_tts_voice_id' => $this->narrator_tts_voice_id,
            'narrator_voice_speed'  => $this->narrator_voice_speed,
            'cover_image_url'       => $this->cover_image_url,
            'status'              => $this->status,

            'visual_style_id'       => $this->visual_style_id,
            'storytelling_style_id' => $this->storytelling_style_id,

            'visual_style' => $this->whenLoaded('visualStyle', fn () =>
                $this->visualStyle ? [
                    'id'               => $this->visualStyle->id,
                    'name'             => $this->visualStyle->name,
                    'sample_image_url' => $this->visualStyle->sample_image_url,
                    'description'      => $this->visualStyle->description,
                ] : null
            ),

            'storytelling_style' => $this->whenLoaded('storytellingStyle', fn () =>
                $this->storytellingStyle ? [
                    'id'               => $this->storytellingStyle->id,
                    'name'             => $this->storytellingStyle->name,
                    'sample_image_url' => $this->storytellingStyle->sample_image_url,
                    'description'      => $this->storytellingStyle->description,
                ] : null
            ),

            'context' => $this->whenLoaded('projectContext', fn () =>
                $this->projectContext ? [
                    'era'             => $this->projectContext->era,
                    'place'           => $this->projectContext->place,
                    'people'          => $this->projectContext->people,
                    'costume'         => $this->projectContext->costume,
                    'architecture'    => $this->projectContext->architecture,
                    'signage_text'    => $this->projectContext->signage_text,
                    'life_details'    => $this->projectContext->life_details,
                    'negative_prompt' => $this->projectContext->negative_prompt,
                ] : null
            ),

            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}