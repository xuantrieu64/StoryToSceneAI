<?php

namespace App\Http\Requests\Story;

use Illuminate\Foundation\Http\FormRequest;

class BulkDeleteChaptersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'chapter_ids' => ['required', 'array', 'min:1'],
            'chapter_ids.*' => ['required', 'integer', 'min:1'],
        ];
    }
}
