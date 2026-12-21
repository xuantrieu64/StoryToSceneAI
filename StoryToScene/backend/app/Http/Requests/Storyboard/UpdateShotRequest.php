<?php

namespace App\Http\Requests\Storyboard;

use Illuminate\Foundation\Http\FormRequest;

class UpdateShotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'description' => ['sometimes', 'required', 'string', 'max:2000'],
            'visual_prompt' => ['nullable', 'string', 'max:2000'],
            'motion_prompt' => ['nullable', 'string', 'max:2000'],
            'shot_size' => ['nullable', 'string', 'max:30'],
            'camera_movement' => ['nullable', 'string', 'max:100'],
            'transition' => ['nullable', 'string', 'max:100'],
            'dialogue_kind' => ['nullable', 'string', 'in:dialogue,narration'],
            'speaker_name' => ['nullable', 'string', 'max:100'],
            'dialogue_text' => ['nullable', 'string', 'max:2000'],
            'delivery' => ['nullable', 'string', 'max:100'],
            'sound_fx_description' => ['nullable', 'string', 'max:500'],
            'duration_seconds' => ['sometimes', 'numeric', 'min:1', 'max:60'],
            'character_names' => ['nullable', 'array'],
            'character_names.*' => ['string', 'max:100'],
            'image_data_url' => ['nullable', 'string', 'max:10000000'],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }
}
