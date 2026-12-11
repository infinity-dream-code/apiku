<?php

namespace App\Http\Requests\Api;

use App\Support\PhoneNumber;
use Illuminate\Validation\Rule;

class UpdateEmergencyContactRequest extends ApiFormRequest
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
        $contactId = $this->route('id');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'phone' => [
                'sometimes',
                'required',
                'string',
                'min:10',
                'max:18',
                'regex:/^(08\d{8,16}|62\d{8,16})$/',
                Rule::unique('emergency_contacts', 'phone')
                    ->where(fn ($q) => $q->where('user_id', $this->user()->id))
                    ->ignore($contactId),
            ],
            'relationship' => ['nullable', 'string', 'max:50'],
            'is_primary' => ['sometimes', 'boolean'],
            'notify_on_sos' => ['sometimes', 'boolean'],
            'notify_on_need_help' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return PhoneNumber::messages();
    }
}
