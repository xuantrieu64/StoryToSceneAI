<?php

namespace App\Http\Requests\Character;

use Illuminate\Foundation\Http\FormRequest;

class ApproveCharacterImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
