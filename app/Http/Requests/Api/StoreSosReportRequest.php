<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

class StoreSosReportRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Swagger example sering mengisi 0; anggap sebagai null.
        if ($this->input('earthquake_event_id') === 0 || $this->input('earthquake_event_id') === '0') {
            $this->merge(['earthquake_event_id' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'trigger_type' => ['required', Rule::in(['manual', 'safety_need_help', 'auto'])],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'location_accuracy_m' => ['nullable', 'numeric', 'min:0'],
            'location_updated_at' => ['nullable', 'date'],
            'earthquake_event_id' => ['nullable', 'integer', 'exists:earthquake_events,id'],
            'message' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
