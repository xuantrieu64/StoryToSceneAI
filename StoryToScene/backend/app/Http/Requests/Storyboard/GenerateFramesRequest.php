<?php

namespace App\Http\Requests\Storyboard;

use Illuminate\Foundation\Http\FormRequest;

class GenerateFramesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tier' => ['required', 'string', 'in:standard,premium'],
            'shot_numbers' => ['nullable', 'array'],
            'shot_numbers.*' => ['integer', 'min:1'],
        ];
    }
}
