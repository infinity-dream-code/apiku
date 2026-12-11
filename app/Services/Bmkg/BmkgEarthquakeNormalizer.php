<?php

namespace App\Services\Bmkg;

use App\Services\Bmkg\Dto\NormalizedEarthquake;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class BmkgEarthquakeNormalizer
{
    /**
     * Normalize Infogempa payload into zero or more validated events.
     * Failed / incomplete items are skipped (never treated as earthquakes).
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, NormalizedEarthquake>
     */
    public function normalize(array $payload, string $sourceFeed): array
    {
        $gempa = data_get($payload, 'Infogempa.gempa');

        if ($gempa === null) {
            Log::channel('bmkg')->warning('Payload BMKG tanpa Infogempa.gempa', [
                'feed' => $sourceFeed,
            ]);

            return [];
        }

        $items = $this->isList($gempa) ? $gempa : [$gempa];
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $event = $this->normalizeItem($item, $sourceFeed);

            if ($event !== null) {
                $normalized[] = $event;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function normalizeItem(array $item, string $sourceFeed): ?NormalizedEarthquake
    {
        $datetime = $this->parseDatetime($item['DateTime'] ?? null);
        $coords = $this->parseCoordinates($item['Coordinates'] ?? null);
        $magnitude = $this->parseMagnitude($item['Magnitude'] ?? null);
        $depthKm = $this->parseDepth($item['Kedalaman'] ?? null);
        $region = isset($item['Wilayah']) ? trim((string) $item['Wilayah']) : '';

        if ($datetime === null || $coords === null || $magnitude === null || $depthKm === null || $region === '') {
            Log::channel('bmkg')->info('Item BMKG dilewati karena field wajib tidak valid', [
                'feed' => $sourceFeed,
                'item' => $item,
            ]);

            return null;
        }

        [$latitude, $longitude] = $coords;
        $shakemapFile = isset($item['Shakemap']) ? trim((string) $item['Shakemap']) : null;
        $shakemapFile = $shakemapFile !== '' ? $shakemapFile : null;

        return new NormalizedEarthquake(
            fingerprint: $this->fingerprint($datetime, $latitude, $longitude, $magnitude, $depthKm),
            bmkgDatetime: $datetime,
            latitude: $latitude,
            longitude: $longitude,
            magnitude: $magnitude,
            depthKm: $depthKm,
            region: $region,
            potency: $this->nullableString($item['Potensi'] ?? null),
            felt: $this->nullableString($item['Dirasakan'] ?? null),
            shakemapFile: $shakemapFile,
            shakemapUrl: $shakemapFile
                ? rtrim((string) config('bmkg.shakemap_base_url'), '/').'/'.$shakemapFile
                : null,
            sourceFeed: $sourceFeed,
            rawPayload: $item,
        );
    }

    public function fingerprint(
        string $datetime,
        float $latitude,
        float $longitude,
        float $magnitude,
        float $depthKm
    ): string {
        $parts = [
            $datetime,
            number_format(round($latitude, 2), 2, '.', ''),
            number_format(round($longitude, 2), 2, '.', ''),
            number_format($magnitude, 1, '.', ''),
            number_format($depthKm, 1, '.', ''),
        ];

        return hash('sha256', implode('|', $parts));
    }

    private function parseDatetime(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->utc()->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function parseCoordinates(mixed $value): ?array
    {
        if (! is_string($value) || ! str_contains($value, ',')) {
            return null;
        }

        [$latRaw, $lonRaw] = array_map('trim', explode(',', $value, 2));

        if (! is_numeric($latRaw) || ! is_numeric($lonRaw)) {
            return null;
        }

        $latitude = (float) $latRaw;
        $longitude = (float) $lonRaw;

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        return [$latitude, $longitude];
    }

    private function parseMagnitude(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $magnitude = (float) $value;

        return ($magnitude > 0 && $magnitude <= 12) ? $magnitude : null;
    }

    private function parseDepth(mixed $value): ?float
    {
        if (is_numeric($value)) {
            $depth = (float) $value;

            return $depth >= 0 ? $depth : null;
        }

        if (! is_string($value)) {
            return null;
        }

        if (! preg_match('/([0-9]+(?:\.[0-9]+)?)/', $value, $matches)) {
            return null;
        }

        return (float) $matches[1];
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' || $string === '-' ? null : $string;
    }

    private function isList(mixed $value): bool
    {
        return is_array($value) && array_is_list($value);
    }
}
