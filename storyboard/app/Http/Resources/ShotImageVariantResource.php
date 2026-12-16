<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShotImageVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'shot_id' => (string) $this->shot_id,
            'image_url' => $this->image_url,
            'cloudinary_public_id' => $this->cloudinary_public_id,
            'prompt_used' => $this->prompt_used,
            'tier' => $this->tier,
            'reference_image_ids_json' => $this->reference_image_ids_json ?? [],
            'ai_job_id' => $this->ai_job_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
