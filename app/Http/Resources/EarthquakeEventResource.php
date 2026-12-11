<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EarthquakeEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'datetime' => optional($this->bmkg_datetime)?->toIso8601String(),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'magnitude' => $this->magnitude,
            'depth_km' => $this->depth_km,
            'region' => $this->region,
            'potency' => $this->potency,
            'felt' => $this->felt,
            'shakemap_url' => $this->shakemap_url,
            'source_feed' => $this->source_feed,
            'first_seen_at' => optional($this->first_seen_at)?->toIso8601String(),
            'last_updated_at' => optional($this->last_updated_at)?->toIso8601String(),
            'attribution' => $this->source_feed === 'demo'
                ? 'DEMO — simulasi uji, bukan data BMKG'
                : 'BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)',
            'is_demo' => $this->source_feed === 'demo',
        ];
    }
}
