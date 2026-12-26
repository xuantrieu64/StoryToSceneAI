<?php

namespace App\Http\Requests\Character;

use Illuminate\Foundation\Http\FormRequest;

class GenerateCharacterImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tier' => ['required', 'string', 'in:standard,premium'],
            'prompt' => ['nullable', 'string', 'max:2000'],
            'reference_image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'reference_image_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
