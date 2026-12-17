<?php

namespace App\Http\Requests\VisualStyle;

use Illuminate\Foundation\Http\FormRequest;

class VisualStyleRequest extends FormRequest
{
    public function authoriza(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'description' => ['nullable', 'string'],
            'style_prompt' => ['required', 'string'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui long nhap ten phong cach hinh anh',
            'image_url.url' => 'Vui long nhap duong dan hinh anh hop le',
            'description.max' => 'Vui long nhap mo ta khong qua 255 ky tu',
        ];
    }
}
