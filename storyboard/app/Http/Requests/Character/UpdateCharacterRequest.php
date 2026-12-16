<?php

namespace App\Http\Requests\Character;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCharacterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'role_type' => ['nullable', 'string', 'max:30'],
            'description' => ['sometimes', 'required', 'string', 'max:2000'],
            'is_locked' => ['sometimes', 'boolean'],
            'episode_ids' => ['sometimes', 'array'],
            'episode_ids.*' => ['string'],
        ];
    }
}
