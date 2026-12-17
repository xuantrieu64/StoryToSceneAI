<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class VerifyTwoFactorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'otp' => [
                'nullable',
                'required_without:recovery_code',
                'digits:6',
                'prohibits:recovery_code',
            ],
            'recovery_code' => [
                'nullable',
                'required_without:otp',
                'string',
                'regex:/^[a-z0-9]{4}-[a-z0-9]{4}$/',
                'prohibits:otp',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'otp.required_without' => __('Vui lòng nhập mã OTP hoặc mã khôi phục.'),
            'otp.digits' => __('Mã OTP phải gồm 6 chữ số.'),
            'otp.prohibits' => __('Chỉ được cung cấp OTP hoặc mã khôi phục.'),
            'recovery_code.required_without' => __('Vui lòng nhập mã OTP hoặc mã khôi phục.'),
            'recovery_code.regex' => __('Mã khôi phục không đúng định dạng.'),
            'recovery_code.prohibits' => __('Chỉ được cung cấp OTP hoặc mã khôi phục.'),
        ];
    }
}
