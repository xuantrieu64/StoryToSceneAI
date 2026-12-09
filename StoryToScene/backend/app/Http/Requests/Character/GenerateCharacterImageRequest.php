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
        ];
    }
}
