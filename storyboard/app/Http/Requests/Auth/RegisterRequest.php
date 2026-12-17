<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->where(
                    fn ($query) => $query->whereNull('deleted_at')->whereNotNull('email_verified_at'),
                ),
            ],
            'password' => [
                'required',
                'string',
                Password::min(8)->letters()->mixedCase()->numbers()->symbols(),
                'confirmed',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email', '')))]);
    }

    public function messages(): array
    {
        return [
            'name.required' => __('Vui lòng nhập họ tên.'),
            'email.required' => __('Vui lòng nhập email.'),
            'email.email' => __('Email không hợp lệ.'),
            'email.unique' => __('Không thể đăng ký bằng email này.'),
            'password.required' => __('Vui lòng nhập mật khẩu.'),
            'password.confirmed' => __('Xác nhận mật khẩu không khớp.'),
            'password' => __('Mật khẩu phải có ít nhất 8 ký tự, gồm chữ hoa, chữ thường, số và ký tự đặc biệt.'),
        ];
    }
}
