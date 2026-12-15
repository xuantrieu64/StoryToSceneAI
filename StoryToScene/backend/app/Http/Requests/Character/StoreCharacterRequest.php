<?php

namespace App\Http\Requests\Character;

use Illuminate\Foundation\Http\FormRequest;

class StoreCharacterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asset_type' => ['nullable', 'string', 'in:character,location,prop'],
            'name' => ['required', 'string', 'max:100'],
            'role_type' => ['nullable', 'string', 'max:30'],
            'description' => ['required', 'string', 'max:2000'],
            'episode_ids' => ['nullable', 'array'],
            'episode_ids.*' => ['string'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên nhân vật.',
            'name.max' => 'Tên nhân vật không vượt quá 100 ký tự.',
            'description.required' => 'Vui lòng nhập mô tả ngoại hình.',
        ];
    }
}
