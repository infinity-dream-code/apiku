<?php

namespace App\Services\Bmkg\Dto;

class NormalizedEarthquake
{
    public function __construct(
        public readonly string $fingerprint,
        public readonly string $bmkgDatetime,
        public readonly float $latitude,
        public readonly float $longitude,
        public readonly float $magnitude,
        public readonly float $depthKm,
        public readonly string $region,
        public readonly ?string $potency,
        public readonly ?string $felt,
        public readonly ?string $shakemapFile,
        public readonly ?string $shakemapUrl,
        public readonly string $sourceFeed,
        public readonly array $rawPayload,
    ) {
    }

    public function toAttributes(): array
    {
        return [
            'fingerprint' => $this->fingerprint,
            'bmkg_datetime' => $this->bmkgDatetime,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'magnitude' => $this->magnitude,
            'depth_km' => $this->depthKm,
            'region' => $this->region,
            'potency' => $this->potency,
            'felt' => $this->felt,
            'shakemap_file' => $this->shakemapFile,
            'shakemap_url' => $this->shakemapUrl,
            'source_feed' => $this->sourceFeed,
            'raw_payload' => $this->rawPayload,
        ];
    }
}
