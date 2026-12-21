<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class AdminPlanFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('code'))) {
            $updates['code'] = mb_strtolower(trim($this->input('code')));
        }

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function sharedRules(?int $ignorePlanId = null): array
    {
        $codeUnique = Rule::unique('plans', 'code');
        if ($ignorePlanId !== null) {
            $codeUnique->ignore($ignorePlanId);
        }

        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/', $codeUnique],
            'name' => ['required', 'string', 'max:100'],
            'price_vnd' => ['required', 'integer', 'min:0', 'max:9999999999'],
            'duration_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'max_active_projects' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'max_story_words' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'max_script_chars' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'daily_ai_chats_limit' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'daily_std_images_limit' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'daily_prem_images_limit' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'voice_chars_per_cycle' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'included_video_credits' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $price = (int) $this->input('price_vnd', 0);
            $duration = (int) $this->input('duration_days', 0);

            if ($price > 0 && $duration < 1) {
                $validator->errors()->add(
                    'duration_days',
                    __('Gói trả phí phải có thời hạn tối thiểu 1 ngày.')
                );
            }
        });
    }
}
