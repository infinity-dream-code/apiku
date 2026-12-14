<?php

namespace App\Http\Requests\Api;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Validation\Validator;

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
                'phone' => PhoneNumber::canonical($this->input('phone')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => PhoneNumber::rules(),
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $phone = $this->input('phone');
            if (! is_string($phone) || $phone === '') {
                return;
            }

            $variants = PhoneNumber::lookupVariants($phone);
            if ($variants === []) {
                return;
            }

            if (User::query()->whereIn('phone', $variants)->exists()) {
                $validator->errors()->add('phone', 'Nomor HP sudah terdaftar.');
            }
        });
    }

    public function messages(): array
    {
        return array_merge(PhoneNumber::messages(), [
            'phone.unique' => 'Nomor HP sudah terdaftar.',
        ]);
    }
}