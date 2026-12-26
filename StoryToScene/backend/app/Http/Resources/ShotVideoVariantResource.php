<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShotVideoVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'shot_id' => (string) $this->shot_id,
            'source_image_variant_id' => $this->source_image_variant_id !== null ? (string) $this->source_image_variant_id : null,
            'ai_model_id' => $this->ai_model_id !== null ? (string) $this->ai_model_id : null,
            'model' => $this->whenLoaded('aiModel', fn () => $this->aiModel ? [
                'id' => (string) $this->aiModel->id,
                'model_code' => $this->aiModel->model_code,
                'display_name' => $this->aiModel->display_name,
                'tier' => $this->aiModel->tier,
                'provider_name' => $this->aiModel->provider?->provider_name,
            ] : null),
            'video_url' => $this->video_url,
            'cloudinary_public_id' => $this->cloudinary_public_id,
            'motion_prompt_used' => $this->motion_prompt_used,
            'duration_seconds' => (float) $this->duration_seconds,
            'credits_consumed' => (int) $this->credits_consumed,
            'clip_key' => $this->clip_key,
            'ai_job_id' => $this->ai_job_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
