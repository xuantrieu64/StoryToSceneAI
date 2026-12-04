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
            'name' => 'required|string|max:255',
            'sample_image_url' => 'nullable|url',
            'description' => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui long nhap ten phong cach hinh anh',
            'sample_image_url.url' => 'Vui long nhap duong dan hinh anh hop le',
            'description.max' => 'Vui long nhap mo ta khong qua 255 ky tu'
        ];
    }
}