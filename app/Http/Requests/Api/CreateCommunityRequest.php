<?php

namespace App\Http\Requests\Api;

use App\Models\Community;
use App\Support\Nik;
use Illuminate\Validation\Rule;

class CreateCommunityRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'type' => ['nullable', Rule::in([
                Community::TYPE_RT,
                Community::TYPE_RW,
                Community::TYPE_DESA,
                Community::TYPE_INSTANSI,
                Community::TYPE_OTHER,
            ])],
            'province' => ['nullable', 'string', 'max:100'],
            'regency' => ['nullable', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'village' => ['required', 'string', 'max:100'],
            'rw' => ['nullable', 'string', 'max:20'],
            'rt' => ['nullable', 'string', 'max:20'],
            'address_text' => ['nullable', 'string', 'max:255'],
            'roster' => ['nullable', 'array', 'max:2000'],
            'roster.*.nik' => array_merge(Nik::rules(), []),
            'roster.*.name' => ['nullable', 'string', 'max:100'],
            'roster.*.phone' => ['nullable', 'string', 'max:18'],
            'roster.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return Nik::messages('roster.*.nik');
    }
}
