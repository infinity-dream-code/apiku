<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommunityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type,
            'province' => $this->province,
            'regency' => $this->regency,
            'district' => $this->district,
            'village' => $this->village,
            'rw' => $this->rw,
            'rt' => $this->rt,
            'address_text' => $this->address_text,
            'is_active' => (bool) $this->is_active,
            'owner_user_id' => $this->owner_user_id,
            'created_at' => optional($this->created_at)?->toIso8601String(),
        ];
    }
}
