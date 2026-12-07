<?php

namespace App\Http\Requests\Project;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = [];
        if (! $this->has('title') && $this->has('name')) {
            $input['title'] = $this->input('name');
        }
        if (! $this->has('project_type') && $this->has('type')) {
            $input['project_type'] = $this->input('type');
        }
        if (isset($input['project_type'])) {
            $input['project_type'] = ucfirst(strtolower((string) $input['project_type']));
        } elseif ($this->has('project_type')) {
            $input['project_type'] = ucfirst(strtolower((string) $this->input('project_type')));
        }
        if (! $this->has('genre') && ($this->has('genreNote') || $this->has('storyGenreId'))) {
            $input['genre'] = $this->filled('genreNote')
                ? $this->input('genreNote')
                : $this->input('storyGenreId');
        }
        if (! $this->has('target_language') && $this->has('aiLanguage')) {
            $input['target_language'] = $this->input('aiLanguage');
        }
        if (! $this->has('aspect_ratio') && $this->has('aspectRatio')) {
            $input['aspect_ratio'] = $this->input('aspectRatio');
        }
        if (! $this->has('visual_style_id') && $this->has('visualStyleId')) {
            $input['visual_style_id'] = $this->input('visualStyleId');
        }
        if (! $this->has('storytelling_style_id') && $this->has('storytellingStyleId')) {
            $input['storytelling_style_id'] = $this->input('storytellingStyleId');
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
            'title' => ['required', 'string', 'max:120'],
            'project_type' => ['required', Rule::in(['Novel', 'Script'])],
            'genre' => ['required', 'string', 'max:255'],
            'visual_style_id' => ['required', 'integer', Rule::exists('visual_styles', 'id')],
            'storytelling_style_id' => ['required', 'integer', Rule::exists('storytelling_styles', 'id')],
            'aspect_ratio' => ['required', Rule::in(['16:9', '9:16'])],
            'original_story_text' => ['nullable', 'string'],
            'target_language' => ['required', Rule::in(['vi', 'en'])],
            'context' => [
                'sometimes',
                'required',
                'array:era,people,place,costume,architecture,signage_text,life_details,negative_prompt',
            ],
            'context.era' => ['nullable', 'string', 'max:255'],
            'context.people' => ['nullable', 'string', 'max:500'],
            'context.place' => ['nullable', 'string', 'max:500'],
            'context.costume' => ['nullable', 'string', 'max:500'],
            'context.architecture' => ['nullable', 'string', 'max:500'],
            'context.signage_text' => ['nullable', 'string', 'max:255'],
            'context.life_details' => ['nullable', 'string', 'max:500'],
            'context.negative_prompt' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập tên dự án.',
            'title.max' => 'Tên dự án không được vượt quá 120 ký tự.',
            'project_type.required' => 'Vui lòng chọn loại dự án.',
            'project_type.in' => 'Loại dự án không hợp lệ.',
            'aspect_ratio.in' => 'Tỷ lệ video không hợp lệ.',
            'target_language.in' => 'Ngôn ngữ AI không hợp lệ.',
            'visual_style_id.exists'       => 'Phong cách hình ảnh không tồn tại.',
            'storytelling_style_id.exists' => 'Phong cách kể chuyện không tồn tại.',
            'original_story_text.required' => 'Nội dung câu chuyện gốc không hợp lệ.',
            'context.array' => 'Dữ liệu bối cảnh không hợp lệ.',
        ];
    }
}
