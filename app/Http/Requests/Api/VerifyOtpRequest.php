<?php

namespace App\Http\Requests\Api;

use App\Models\OtpCode;
use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;

class VerifyOtpRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge(['phone' => PhoneNumber::normalize($this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        return [
            'phone' => PhoneNumber::rules(),
            'code' => ['required', 'string', 'min:4', 'max:8'],
            'purpose' => [
                'nullable',
                'string',
                Rule::in([
                    OtpCode::PURPOSE_REGISTER,
                    OtpCode::PURPOSE_EMERGENCY_CONTACT,
                    OtpCode::PURPOSE_LOGIN,
                ]),
            ],
        ];
    }

    public function messages(): array
    {
        return PhoneNumber::messages();
    }
}
