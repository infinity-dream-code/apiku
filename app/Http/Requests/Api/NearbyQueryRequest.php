<?php

namespace App\Http\Requests\Api;

class NearbyQueryRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_m' => ['nullable', 'integer', 'min:500', 'max:20000'],
            'type' => ['nullable', 'string', 'in:hospital,clinic,puskesmas,dentist,other'],
        ];
    }
}
