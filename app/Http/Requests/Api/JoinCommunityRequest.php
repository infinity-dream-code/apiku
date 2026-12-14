<?php

namespace App\Http\Requests\Api;

use App\Support\Nik;

class JoinCommunityRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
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
            'nik' => Nik::rules(),
        ];
    }

    public function messages(): array
    {
        return Nik::messages();
    }
}
