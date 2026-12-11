<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

class StoreEmergencyContactRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => [
                'required',
                'string',
                'max:20',
                Rule::unique('emergency_contacts', 'phone')->where(fn ($q) => $q->where('user_id', $this->user()->id)),
            ],
            'relationship' => ['nullable', 'string', 'max:50'],
            'is_primary' => ['sometimes', 'boolean'],
            'notify_on_sos' => ['sometimes', 'boolean'],
            'notify_on_need_help' => ['sometimes', 'boolean'],
        ];
    }
}
