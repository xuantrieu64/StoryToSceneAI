<?php

namespace App\Http\Requests\Storyboard;

use Illuminate\Foundation\Http\FormRequest;

class DirectorChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:4000'],
            'model_code' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'message.required' => 'Vui lòng nhập yêu cầu cho Trợ lý đạo diễn.',
        ];
    }
}
