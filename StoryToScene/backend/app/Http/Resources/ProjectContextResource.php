<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectContextResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'era'             => $this->era,
            'people'          => $this->people,
            'place'           => $this->place,
            'costume'         => $this->costume,
            'architecture'    => $this->architecture,
            'signage_text'    => $this->signage_text,
            'life_details'    => $this->life_details,
            'negative_prompt' => $this->negative_prompt,
            'source'          => $this->source,
        ];
    }
}