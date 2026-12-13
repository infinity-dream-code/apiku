<?php

namespace App\Http\Requests\Api;

use App\Support\Nik;
use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;

class RegisterCommunityMemberRequest extends ApiFormRequest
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
        if ($this->has('nik')) {
            $this->merge(['nik' => Nik::normalize($this->input('nik'))]);
        }
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:80'],
            'nik' => array_merge(Nik::rules(), [
                Rule::unique('users', 'nik'),
            ]),
            'name' => ['required', 'string', 'max:100'],
            'phone' => array_merge(PhoneNumber::rules(), [
                Rule::unique('users', 'phone'),
            ]),
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return array_merge(PhoneNumber::messages(), Nik::messages());
    }
}
