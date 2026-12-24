<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'storyboard_id' => (string) $this->storyboard_id,
            'scene_id' => (string) $this->scene_id,
            'shot_number' => (int) $this->shot_number,
            'order_index' => (float) $this->order_index,
            'description' => $this->description,
            'visual_prompt' => $this->visual_prompt,
            'motion_prompt' => $this->motion_prompt,
            'shot_size' => $this->shot_size,
            'camera_movement' => $this->camera_movement,
            'transition' => $this->transition,
            'dialogue_kind' => $this->dialogue_kind,
            'speaker_asset_id' => $this->speaker_asset_id !== null ? (string) $this->speaker_asset_id : null,
            'speaker_name' => $this->speaker_name,
            'dialogue_text' => $this->dialogue_text,
            'delivery' => $this->delivery,
            'sound_fx_description' => $this->sound_fx_description,
            'duration_seconds' => (float) $this->duration_seconds,
            'active_image_variant_id' => $this->active_image_variant_id !== null ? (string) $this->active_image_variant_id : null,
            'active_video_variant_id' => $this->active_video_variant_id !== null ? (string) $this->active_video_variant_id : null,
            'active_audio_id' => $this->active_audio_id !== null ? (string) $this->active_audio_id : null,
            'active_image_variant' => new ShotImageVariantResource($this->whenLoaded('activeImageVariant')),
            'active_video_variant' => $this->whenLoaded(
                'activeVideoVariant',
                fn () => $this->activeVideoVariant ? new ShotVideoVariantResource($this->activeVideoVariant) : null,
            ),
            'active_audio' => $this->whenLoaded(
                'activeAudio',
                fn () => $this->activeAudio ? new ShotAudioResource($this->activeAudio) : null,
            ),
            'image_variants' => ShotImageVariantResource::collection($this->whenLoaded('imageVariants')),
            'video_variants' => ShotVideoVariantResource::collection($this->whenLoaded('videoVariants')),
            'scene' => $this->whenLoaded('scene', fn () => [
                'id' => (string) $this->scene->id,
                'scene_order' => (int) $this->scene->scene_order,
                'title' => $this->scene->title,
                'description' => $this->scene->description,
            ]),
            'assets' => $this->whenLoaded('assets', fn () => $this->assets->map(fn ($asset) => [
                'id' => (string) $asset->id,
                'name' => $asset->name,
                'asset_type' => $asset->asset_type,
                'approved_image_id' => $asset->approved_image_id !== null ? (string) $asset->approved_image_id : null,
                'approved_image_url' => $asset->relationLoaded('approvedImage') ? $asset->approvedImage?->image_url : null,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
