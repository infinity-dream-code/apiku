<?php

namespace App\Http\Requests\Api;

use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;

class StoreEmergencyContactRequest extends ApiFormRequest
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
        $otpRequired = (bool) config('selamet.otp.required_on_emergency_contact', true);

        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => array_merge(PhoneNumber::rules(), [
                Rule::unique('emergency_contacts', 'phone')->where(
                    fn ($q) => $q->where('user_id', $this->user()->id)
                ),
            ]),
            'relationship' => ['nullable', 'string', 'max:50'],
            'is_primary' => ['sometimes', 'boolean'],
            'notify_on_sos' => ['sometimes', 'boolean'],
            'notify_on_need_help' => ['sometimes', 'boolean'],
            'verification_token' => [$otpRequired ? 'required' : 'nullable', 'string', 'min:20', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return array_merge(PhoneNumber::messages(), [
            'verification_token.required' => 'Verifikasi OTP kontak darurat wajib sebelum disimpan.',
        ]);
    }
}
