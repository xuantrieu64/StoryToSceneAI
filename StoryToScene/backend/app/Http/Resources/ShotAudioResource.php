<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShotAudioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'shot_id' => (string) $this->shot_id,
            'audio_url' => $this->audio_url,
            'cloudinary_public_id' => $this->cloudinary_public_id,
            'tts_voice_id' => (int) $this->tts_voice_id,
            'speed_rate' => $this->speed_rate,
            'source_text_hash' => $this->source_text_hash,
            'char_count' => (int) $this->char_count,
            'audio_duration_seconds' => (float) $this->audio_duration_seconds,
            'ai_job_id' => $this->ai_job_id,
            'voice' => new TtsVoiceResource($this->whenLoaded('voice')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
