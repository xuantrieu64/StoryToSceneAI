<?php

namespace App\Http\Requests\Admin;

use App\Models\TtsVoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class AdminVoiceFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('provider_voice_id') && is_string($this->provider_voice_id)) {
            $this->merge(['provider_voice_id' => trim($this->provider_voice_id)]);
        }
        if ($this->has('label') && is_string($this->label)) {
            $this->merge(['label' => trim($this->label)]);
        }
        if ($this->has('description') && is_string($this->description)) {
            $desc = trim($this->description);
            $this->merge(['description' => $desc === '' ? null : $desc]);
        }
        if ($this->has('language') && is_string($this->language)) {
            $this->merge(['language' => mb_strtolower(trim($this->language))]);
        }
        if ($this->has('preview_url') && is_string($this->preview_url)) {
            $url = trim($this->preview_url);
            $this->merge(['preview_url' => $url === '' ? null : $url]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function sharedRules(?int $ignoreVoiceId = null): array
    {
        $uniqueRule = Rule::unique('tts_voices', 'provider_voice_id');
        if ($ignoreVoiceId !== null) {
            $uniqueRule->ignore($ignoreVoiceId);
        }

        return [
            'provider_voice_id' => [
                'required',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9._:-]+$/',
                $uniqueRule,
            ],
            'provider' => ['nullable', 'string', Rule::in(TtsVoice::PROVIDERS)],
            'label' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', 'string', Rule::in(TtsVoice::GENDERS)],
            'language' => ['required', 'string', 'max:20', 'regex:/^[a-z]{2}(-[a-z0-9]+)?$/'],
            'preview_url' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }
                    $isRelativeStorage = str_starts_with($value, '/storage/');
                    $isHttpUrl = filter_var($value, FILTER_VALIDATE_URL) !== false
                        && preg_match('/^https?:\/\//i', $value) === 1;
                    if (! $isRelativeStorage && ! $isHttpUrl) {
                        $fail(__('Đường dẫn file nghe thử không hợp lệ (dùng URL http/https hoặc file đã tải lên).'));
                    }
                },
            ],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
