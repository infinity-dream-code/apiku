<?php

namespace App\Services\Bmkg;

use App\Services\Bmkg\Dto\NormalizedObservation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class InaTewsGeoJsonNormalizer
{
    /**
     * Normalize InaTEWS FeatureCollection (lastQL / gempaQL).
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, NormalizedObservation>
     */
    public function normalize(array $payload, string $sourceKey): array
    {
        $features = $payload['features'] ?? null;

        if (! is_array($features)) {
            Log::channel('bmkg')->warning('Payload InaTEWS GeoJSON tanpa features', [
                'source' => $sourceKey,
            ]);

            return [];
        }

        $source = config("bmkg.sources.{$sourceKey}", []);
        $maxItems = (int) ($source['max_items'] ?? 50);
        $lookbackHours = $source['lookback_hours'] ?? null;
        $cutoff = is_numeric($lookbackHours)
            ? Carbon::now('UTC')->subHours((int) $lookbackHours)
            : null;

        $normalized = [];

        foreach ($features as $feature) {
            if (! is_array($feature)) {
                continue;
            }

            $item = $this->normalizeFeature($feature, $sourceKey, $source);

            if ($item === null) {
                continue;
            }

            if ($cutoff !== null) {
                try {
                    if (Carbon::parse($item->occurredAt)->lt($cutoff)) {
                        continue;
                    }
                } catch (\Throwable) {
                    continue;
                }
            }

            $normalized[] = $item;

            if ($maxItems > 0 && count($normalized) >= $maxItems) {
                break;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $feature
     * @param  array<string, mixed>  $source
     */
    private function normalizeFeature(array $feature, string $sourceKey, array $source): ?NormalizedObservation
    {
        $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
        $geometry = is_array($feature['geometry'] ?? null) ? $feature['geometry'] : [];
        $coords = is_array($geometry['coordinates'] ?? null) ? $geometry['coordinates'] : [];

        if (count($coords) < 2 || ! is_numeric($coords[0]) || ! is_numeric($coords[1])) {
            return null;
        }

        $longitude = (float) $coords[0];
        $latitude = (float) $coords[1];

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        $occurredAt = $this->parseDatetime($props['time'] ?? null);
        $magnitude = $this->parseFloat($props['mag'] ?? null, 0.01, 12);
        $depthKm = $this->parseFloat($props['depth'] ?? null, 0, 1000);

        if ($occurredAt === null || $magnitude === null || $depthKm === null) {
            Log::channel('bmkg')->info('Feature InaTEWS dilewati (field wajib invalid)', [
                'source' => $sourceKey,
                'id' => $props['id'] ?? null,
            ]);

            return null;
        }

        $sourceEventId = isset($props['id']) ? trim((string) $props['id']) : null;
        $sourceEventId = $sourceEventId !== '' ? $sourceEventId : null;
        $region = $this->nullableString($props['place'] ?? null) ?? 'Unknown';

        $fingerprint = $sourceEventId !== null
            ? hash('sha256', $sourceKey.'|id|'.$sourceEventId)
            : hash('sha256', implode('|', [
                $sourceKey,
                $occurredAt,
                number_format(round($latitude, 3), 3, '.', ''),
                number_format(round($longitude, 3), 3, '.', ''),
                number_format($magnitude, 2, '.', ''),
                number_format($depthKm, 1, '.', ''),
            ]));

        return new NormalizedObservation(
            sourceKey: $sourceKey,
            sourceGroup: (string) ($source['group'] ?? 'inatews'),
            sourceRole: (string) ($source['role'] ?? 'early_detection'),
            observationFingerprint: $fingerprint,
            sourceEventId: $sourceEventId,
            occurredAt: $occurredAt,
            latitude: $latitude,
            longitude: $longitude,
            magnitude: $magnitude,
            depthKm: $depthKm,
            region: $region,
            potency: null,
            felt: null,
            headline: null,
            narrative: null,
            shakemapFile: null,
            shakemapUrl: null,
            phase: $this->nullableString($props['fase'] ?? null),
            sourceStatus: $this->nullableString($props['status'] ?? null),
            dataQuality: (string) ($source['quality'] ?? 'preliminary'),
            rawPayload: $feature,
            extraFields: array_diff_key($props, array_flip([
                'id', 'time', 'mag', 'place', 'fase', 'status', 'depth',
            ])),
        );
    }

    private function parseDatetime(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            // InaTEWS time biasanya WIB tanpa timezone; treat as Asia/Jakarta.
            return Carbon::parse($value, 'Asia/Jakarta')->utc()->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseFloat(mixed $value, float $min, float $max): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return ($number >= $min && $number <= $max) ? $number : null;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }
}
