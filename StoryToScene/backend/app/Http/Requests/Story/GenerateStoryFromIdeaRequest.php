<?php

namespace App\Http\Requests\Story;

use Illuminate\Foundation\Http\FormRequest;

class GenerateStoryFromIdeaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idea' => ['required', 'string', 'min:10', 'max:2000'],
            'target_seconds' => ['nullable', 'integer', 'min:15', 'max:300'],
        ];
    }

    public function messages(): array
    {
        return [
            'idea.required' => 'Vui lòng nhập ý tưởng ngắn để AI viết thành truyện.',
            'idea.min' => 'Ý tưởng cần ít nhất 10 ký tự để AI triển khai bối cảnh và thoại.',
        ];
    }
}
