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
            'project_type' => ['required', Rule::in(['novel', 'script'])],
            'genre' => ['nullable', 'string', 'max:100'],
            'visual_style_id' => ['nullable', 'string', 'max:100'],
            'storytelling_style_id' => ['nullable', 'string', 'max:100'],
            'aspect_ratio' => ['required', Rule::in(['16:9', '9:16'])],
            'target_language' => ['required', Rule::in(['vi', 'en'])],
            'setting' => [
                'sometimes',
                'nullable',
                'array:era,location,people,costume,architecture,signage,dailyLife,forbidden',
            ],
            'setting.era' => ['nullable', 'string', 'max:255'],
            'setting.location' => ['nullable', 'string', 'max:500'],
            'setting.people' => ['nullable', 'string', 'max:500'],
            'setting.costume' => ['nullable', 'string', 'max:500'],
            'setting.architecture' => ['nullable', 'string', 'max:500'],
            'setting.signage' => ['nullable', 'string', 'max:255'],
            'setting.dailyLife' => ['nullable', 'string', 'max:500'],
            'setting.forbidden' => ['nullable', 'string'],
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
            'setting.array' => 'Dữ liệu bối cảnh không hợp lệ.',
        ];
    }
}
