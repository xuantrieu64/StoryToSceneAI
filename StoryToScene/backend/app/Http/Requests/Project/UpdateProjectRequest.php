<?php

namespace App\Http\Requests\Project;

use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Phân quyền xử lý ở Policy/Controller
    }

    public function rules(): array
    {
        return [
            'project_type'          => ['sometimes', 'required', 'string', Rule::in(['Novel', 'Script'])],
            'title'                  => ['sometimes', 'required', 'string', 'max:255'],
            'genre'                  => ['sometimes', 'required', 'string', 'max:255'],
            'visual_style_id'        => ['sometimes', 'required', 'integer', 'exists:visual_styles,id'],
            'storytelling_style_id'  => ['sometimes', 'required', 'integer', 'exists:storytelling_styles,id'],
            'target_language'        => ['sometimes', 'required', 'string', Rule::in(['vi', 'en'])],
            'aspect_ratio'           => ['sometimes', 'required', 'string', Rule::in(['16:9', '9:16'])],
            'summary'                => ['nullable', 'string'],

            'context'                    => ['nullable', 'array'],
            'context.era'                => ['nullable', 'string', 'max:255'],
            'context.people'             => ['nullable', 'string', 'max:500'],
            'context.place'              => ['nullable', 'string', 'max:500'],
            'context.costume'            => ['nullable', 'string', 'max:500'],
            'context.architecture'       => ['nullable', 'string', 'max:500'],
            'context.signage_text'       => ['nullable', 'string', 'max:255'],
            'context.life_details'       => ['nullable', 'string', 'max:500'],
            'context.negative_prompt'    => ['nullable', 'string'],
        ];
    }
}
