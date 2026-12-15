<?php

namespace App\Http\Requests\Story;

use Illuminate\Foundation\Http\FormRequest;

class SaveStorySourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source' => ['required', 'string'],
            'source_type' => ['nullable', 'string', 'in:text,txt,docx'],
            'file_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'source.required' => 'Nội dung bản gốc truyện không được để trống.',
        ];
    }
}
