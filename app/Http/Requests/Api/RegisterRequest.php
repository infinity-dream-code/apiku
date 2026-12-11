<?php

namespace App\Http\Requests\Api;

use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;

class RegisterRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge([
                'phone' => PhoneNumber::normalize($this->input('phone')),
            ]);
        }
    }

    public function rules(): array
    {
        $otpRequired = (bool) config('selamet.otp.required_on_register', true);

        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => array_merge(PhoneNumber::rules(), [
                Rule::unique('users', 'phone'),
            ]),
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'verification_token' => [$otpRequired ? 'required' : 'nullable', 'string', 'min:20', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return array_merge(PhoneNumber::messages(), [
            'verification_token.required' => 'Verifikasi OTP wajib. Kirim OTP dulu lalu verifikasi.',
        ]);
    }
}
