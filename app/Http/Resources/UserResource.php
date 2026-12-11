<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'last_known_latitude' => $this->last_known_latitude,
            'last_known_longitude' => $this->last_known_longitude,
            'last_location_at' => optional($this->last_location_at)?->toIso8601String(),
            'last_location_accuracy_m' => $this->last_location_accuracy_m,
            'is_active' => $this->is_active,
            'created_at' => optional($this->created_at)?->toIso8601String(),
        ];
    }
}
