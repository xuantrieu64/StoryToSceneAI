<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectAssetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'project_id' => (string) $this->project_id,
            'asset_type' => $this->asset_type,
            'name' => $this->name,
            'role_type' => $this->role_type,
            'description' => $this->description ?? '',
            'visual_prompt' => $this->visual_prompt,
            'is_locked' => (bool) $this->is_locked,
            'approved_image_id' => $this->approved_image_id !== null ? (string) $this->approved_image_id : null,
            'lock_metadata_json' => $this->lock_metadata_json ?? [],
            'approved_image' => $this->whenLoaded(
                'approvedImage',
                fn () => $this->approvedImage ? new ProjectAssetImageResource($this->approvedImage) : null,
            ),
            'images' => ProjectAssetImageResource::collection($this->whenLoaded('images')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
