<?php

namespace App\Http\Requests\Api;

use App\Models\CheckIn;
use Illuminate\Validation\Rule;

class RespondCheckInRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'answer' => ['required', Rule::in([CheckIn::STATUS_YES, CheckIn::STATUS_NO, 'Ya', 'Tidak', 'ya', 'tidak'])],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('answer')) {
            $map = [
                'ya' => CheckIn::STATUS_YES,
                'tidak' => CheckIn::STATUS_NO,
            ];
            $raw = strtolower(trim((string) $this->input('answer')));
            $this->merge([
                'answer' => $map[$raw] ?? strtoupper((string) $this->input('answer')),
            ]);
        }
    }
}
