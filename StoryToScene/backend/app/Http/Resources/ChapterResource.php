<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChapterResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $volume = $this->section_type && $this->section_type !== 'main'
            ? $this->section_type
            : 'Chính văn';

        return [
            'id' => (string) $this->id,
            'index' => (int) $this->chapter_number,
            'label' => 'Chương ' . $this->chapter_number,
            'volume' => $volume,
            'title' => $this->title ?? '',
            'content' => $this->content,
            'summary' => $this->summary,
            'wordCount' => (int) $this->word_count,
            'eventsCount' => isset($this->events_count) ? (int) $this->events_count : 0,
            'eventsAnalyzedAt' => $this->events_analyzed_at?->toIso8601String(),
            'events' => EventResource::collection($this->whenLoaded('events')),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
