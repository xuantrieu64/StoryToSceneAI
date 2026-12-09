<?php

namespace App\Http\Requests\ScriptAssistant;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOutlineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'logline' => ['nullable', 'string', 'max:2000'],
            'episodes' => ['required', 'array'],
            'episodes.*.episode_number' => ['required', 'integer', 'min:1', 'distinct'],
            'episodes.*.title' => ['required', 'string', 'max:255'],
            'episodes.*.plot_twist' => ['nullable', 'string', 'max:2000'],
            'episodes.*.cliffhanger' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
