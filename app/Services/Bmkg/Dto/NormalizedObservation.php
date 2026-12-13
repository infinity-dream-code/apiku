<?php

namespace App\Services\Bmkg\Dto;

class NormalizedObservation
{
    /**
     * @param  array<string, mixed>  $rawPayload
     * @param  array<string, mixed>  $extraFields
     */
    public function __construct(
        public readonly string $sourceKey,
        public readonly string $sourceGroup,
        public readonly string $sourceRole,
        public readonly string $observationFingerprint,
        public readonly ?string $sourceEventId,
        public readonly string $occurredAt,
        public readonly float $latitude,
        public readonly float $longitude,
        public readonly float $magnitude,
        public readonly float $depthKm,
        public readonly ?string $region,
        public readonly ?string $potency,
        public readonly ?string $felt,
        public readonly ?string $headline,
        public readonly ?string $narrative,
        public readonly ?string $shakemapFile,
        public readonly ?string $shakemapUrl,
        public readonly ?string $phase,
        public readonly ?string $sourceStatus,
        public readonly string $dataQuality,
        public readonly array $rawPayload,
        public readonly array $extraFields = [],
    ) {
    }

    public static function fromNormalizedEarthquake(NormalizedEarthquake $event): self
    {
        $source = config("bmkg.sources.{$event->sourceFeed}", []);

        $sourceEventId = null;
        if (! empty($event->shakemapFile) && preg_match('/^(\d{14})/', $event->shakemapFile, $m)) {
            $sourceEventId = $m[1];
        }

        return new self(
            sourceKey: $event->sourceFeed,
            sourceGroup: (string) ($source['group'] ?? 'opendata'),
            sourceRole: (string) ($source['role'] ?? 'latest'),
            observationFingerprint: $event->fingerprint,
            sourceEventId: $sourceEventId,
            occurredAt: $event->bmkgDatetime,
            latitude: $event->latitude,
            longitude: $event->longitude,
            magnitude: $event->magnitude,
            depthKm: $event->depthKm,
            region: $event->region,
            potency: $event->potency,
            felt: $event->felt,
            headline: null,
            narrative: null,
            shakemapFile: $event->shakemapFile,
            shakemapUrl: $event->shakemapUrl,
            phase: null,
            sourceStatus: null,
            dataQuality: (string) ($source['quality'] ?? 'confirmed'),
            rawPayload: $event->rawPayload,
            extraFields: [],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toObservationAttributes(): array
    {
        return [
            'source_key' => $this->sourceKey,
            'source_group' => $this->sourceGroup,
            'source_role' => $this->sourceRole,
            'observation_fingerprint' => $this->observationFingerprint,
            'source_event_id' => $this->sourceEventId,
            'occurred_at' => $this->occurredAt,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'magnitude' => $this->magnitude,
            'depth_km' => $this->depthKm,
            'region' => $this->region,
            'potency' => $this->potency,
            'felt' => $this->felt,
            'headline' => $this->headline,
            'narrative' => $this->narrative,
            'shakemap_file' => $this->shakemapFile,
            'shakemap_url' => $this->shakemapUrl,
            'phase' => $this->phase,
            'source_status' => $this->sourceStatus,
            'data_quality' => $this->dataQuality,
            'raw_payload' => $this->rawPayload,
            'extra_fields' => $this->extraFields,
        ];
    }
}
