<?php

namespace App\Http\Requests\StorytellingStyle;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStorytellingStyleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'image' => ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_image' => ['sometimes', 'boolean', 'prohibited_with:image'],
            'description' => ['sometimes', 'nullable', 'string'],
            'narration_prompt' => ['sometimes', 'required', 'string'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
