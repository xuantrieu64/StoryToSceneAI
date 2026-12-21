<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class AdminStyleFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
        }

        if ($this->has('description') && is_string($this->input('description'))) {
            $trimmed = trim($this->input('description'));
            $updates['description'] = $trimmed === '' ? null : $trimmed;
        }

        foreach (['style_prompt', 'narration_prompt'] as $promptKey) {
            if (is_string($this->input($promptKey))) {
                $updates[$promptKey] = trim($this->input($promptKey));
            }
        }

        foreach (['is_active', 'remove_image'] as $boolKey) {
            if ($this->has($boolKey)) {
                $parsed = filter_var($this->input($boolKey), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $updates[$boolKey] = $parsed;
                }
            }
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function sharedRules(string $table, string $promptField, ?int $ignoreId = null): array
    {
        $uniqueName = Rule::unique($table, 'name');
        if ($ignoreId !== null) {
            $uniqueName->ignore($ignoreId);
        }

        return [
            'name' => ['required', 'string', 'max:100', $uniqueName],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_image' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            $promptField => ['required', 'string', 'max:10000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
