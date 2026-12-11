<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

class SimulateDemoEarthquakeRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mode' => ['nullable', Rule::in(['near_me', 'clone_latest'])],
            'magnitude' => ['nullable', 'numeric', 'min:1', 'max:10'],
            'offset_km' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'depth_km' => ['nullable', 'numeric', 'min:1', 'max:700'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'sync' => ['nullable', 'boolean'],
        ];
    }
}
