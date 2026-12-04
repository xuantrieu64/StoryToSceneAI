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
        $project = $this->route('project');
        return $project instanceof Project && $project->user_id === $this->user()->id;
    }

    protected function prepareForValidation(): void
    {
        $map = [
            'name' => 'title',
            'type' => 'project_type',
            'aiLanguage' => 'target_language',
            'aspectRatio' => 'aspect_ratio',
            'visualStyleId' => 'visual_style_id',
            'storytellingStyleId' => 'storytelling_style_id',
        ];

        $input = [];
        foreach ($map as $from => $to) {
            if (!$this->has($to) && $this->has($from)) {
                $input[$to] = $this->input($from);
            }
        }
        if ($input !== []) {
            $this->merge($input);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'project_type' => ['sometimes', 'required', Rule::in(['novel', 'script'])],
            'genre' => ['sometimes', 'nullable', 'string', 'max:100'],
            'visual_style_id' => ['sometimes', 'nullable', 'integer', Rule::exists('visual_styles', 'id')],
            'storytelling_style_id' => ['sometimes', 'nullable', 'integer', Rule::exists('storytelling_styles', 'id')],
            'aspect_ratio' => ['sometimes', 'required', Rule::in(['16:9', '9:16'])],
            'original_story_text' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'target_language' => ['sometimes', 'required', Rule::in(['vi', 'en'])],

            'context' => [
                'sometimes',
                'nullable',
                'array',
                'array:era,place,people,costume,architecture,signage_text,life_details,negative_prompt',
            ],
            'context.era' => ['nullable', 'string', 'max:255'],
            'context.place' => ['nullable', 'string', 'max:500'],
            'context.people' => ['nullable', 'string', 'max:500'],
            'context.costume' => ['nullable', 'string', 'max:500'],
            'context.architecture' => ['nullable', 'string', 'max:500'],
            'context.signage_text' => ['nullable', 'string', 'max:255'],
            'context.life_details' => ['nullable', 'string', 'max:500'],
            'context.negative_prompt' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'visual_style_id.exists' => 'Phong cách hình ảnh không tồn tại.',
            'storytelling_style_id.exists' => 'Phong cách kể chuyện không tồn tại.',
        ];
    }
}
