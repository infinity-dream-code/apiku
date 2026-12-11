<?php

namespace App\Http\Requests\Api;

use App\Models\SafetyConfirmation;
use Illuminate\Validation\Rule;

class StoreSafetyConfirmationRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'earthquake_event_id' => ['required', 'integer', 'exists:earthquake_events,id'],
            'status' => ['required', Rule::in([
                SafetyConfirmation::STATUS_SAFE,
                SafetyConfirmation::STATUS_NEED_HELP,
            ])],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
