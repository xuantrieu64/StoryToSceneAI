<?php

namespace App\Http\Requests\Story;

use Illuminate\Foundation\Http\FormRequest;

class ImportStoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source' => ['nullable', 'string'],
            'source_type' => ['nullable', 'string', 'in:text,txt,docx'],
            'file_name' => ['nullable', 'string', 'max:255'],
            'chapters' => ['required', 'array', 'min:1'],
            'chapters.*.index' => ['required', 'integer', 'min:1', 'distinct'],
            'chapters.*.volume' => ['nullable', 'string', 'max:30'],
            'chapters.*.title' => ['nullable', 'string', 'max:255'],
            'chapters.*.content' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'chapters.required' => 'Vui lòng chọn ít nhất một chương để nhập.',
            'chapters.min' => 'Vui lòng chọn ít nhất một chương để nhập.',
            'chapters.*.index.required' => 'Thiếu số thứ tự chương.',
            'chapters.*.index.distinct' => 'Số thứ tự chương không được trùng lặp.',
            'chapters.*.content.required' => 'Nội dung chương không được để trống.',
        ];
    }
}
