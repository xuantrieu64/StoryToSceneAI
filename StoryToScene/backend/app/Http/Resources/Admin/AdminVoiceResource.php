<?php

namespace App\Http\Resources\Admin;

use App\Models\TtsVoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Biến đổi bản ghi TtsVoice cho giao diện quản trị (/api/admin/voices).
 *
 * @mixin TtsVoice
 */
class AdminVoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $projectsCount = (int) ($this->projects_count ?? 0);
        $assetsCount = (int) ($this->assets_count ?? 0);
        $shotAudiosCount = (int) ($this->shot_audios_count ?? 0);

        return [
            'id' => (int) $this->id,
            'provider_voice_id' => $this->provider_voice_id,
            'provider' => $this->getAttribute('provider') ?: 'resona',
            'label' => $this->label,
            'description' => $this->getAttribute('description'),
            'gender' => $this->gender,
            'language' => $this->language ?: 'vi',
            'preview_url' => $this->preview_url,
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'usage_count' => $projectsCount + $assetsCount + $shotAudiosCount,
            'projects_count' => $projectsCount,
            'assets_count' => $assetsCount,
            'shot_audios_count' => $shotAudiosCount,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
