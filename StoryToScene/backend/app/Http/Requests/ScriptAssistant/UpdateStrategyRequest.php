<?php

namespace App\Http\Requests\ScriptAssistant;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStrategyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_episode_count' => ['nullable', 'integer', 'min:1', 'max:200'],
            'episode_min_seconds' => ['nullable', 'integer', 'min:10', 'max:3600'],
            'episode_max_seconds' => ['nullable', 'integer', 'min:10', 'max:3600'],
            'pacing' => ['nullable', 'string', 'max:1000'],
            'narrative_voice' => ['nullable', 'string', 'max:1000'],
            'retained_elements' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
