<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TtsVoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'provider_voice_id' => $this->provider_voice_id,
            'label' => $this->label,
            'gender' => $this->gender,
            'language' => $this->language,
            'preview_url' => $this->preview_url,
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
