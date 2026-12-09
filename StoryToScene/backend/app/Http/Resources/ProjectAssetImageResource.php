<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectAssetImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'asset_id' => (string) $this->asset_id,
            'version_number' => (int) $this->version_number,
            'image_url' => $this->image_url,
            'cloudinary_public_id' => $this->cloudinary_public_id,
            'prompt_used' => $this->prompt_used,
            'tier' => $this->tier,
            'ai_job_id' => $this->ai_job_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
