<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email') && is_string($this->email)) {
            $this->merge(['email' => mb_strtolower(trim($this->email))]);
        }
        if ($this->has('full_name') && is_string($this->full_name)) {
            $this->merge(['full_name' => trim($this->full_name)]);
        }
        if ($this->password === '') {
            $this->merge(['password' => null]);
        }
    }

    public function rules(): array
    {
        /** @var User|null $target */
        $target = $this->route('user');

        return [
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($target?->id),
            ],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
            'role' => ['required', 'string', Rule::in(User::ROLES)],
            'status' => ['required', 'string', Rule::in(User::STATUSES)],
            'email_verified' => ['sometimes', 'boolean'],
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')],
        ];
    }
}
