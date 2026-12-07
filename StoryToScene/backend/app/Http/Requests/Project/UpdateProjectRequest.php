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
        $user = $this->user();
        $project = $this->route('project');
        $projectId = $project instanceof Project ? $project->getKey() : $project;

        return $user !== null
            && Project::query()->whereKey($projectId)
                ->where('user_id', $user->getAuthIdentifier())
                ->exists();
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
            'genreNote' => 'genre',
        ];

        if (!$this->has('genre') && !$this->has('genreNote') && $this->has('storyGenreId')) {
            $input['genre'] = $this->input('storyGenreId');
        }

        $input = [];
        foreach ($map as $from => $to) {
            if (!$this->has($to) && $this->has($from)) {
                $input[$to] = $this->input($from);
            }
            if (array_key_exists('project_type', $input)) {
                $input['project_type'] = ucfirst(strtolower((string) $input['project_type']));
            } elseif ($this->has('project_type')) {
                $input['project_type'] = ucfirst(strtolower((string) $this->input('project_type')));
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
            'project_type' => ['sometimes', 'required', Rule::in(['Novel', 'Script'])],
            'genre' => ['sometimes', 'required', 'string', 'max:255'],
            'visual_style_id' => ['sometimes', 'required', 'integer', Rule::exists('visual_styles', 'id')],
            'storytelling_style_id' => ['sometimes', 'required', 'integer', Rule::exists('storytelling_styles', 'id')],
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
