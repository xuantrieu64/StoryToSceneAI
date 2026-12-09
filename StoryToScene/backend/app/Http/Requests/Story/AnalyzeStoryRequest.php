<?php

namespace App\Http\Requests\Story;

use Illuminate\Foundation\Http\FormRequest;

class AnalyzeStoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'chapter_ids' => ['nullable', 'array'],
            'chapter_ids.*' => ['integer', 'min:1'],
        ];
    }
}
