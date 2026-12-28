<?php

namespace App\Services\Health;

use App\Services\Location\Haversine;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FaskesService
{
    /**
     * @return list<array{
     *   id: string,
     *   name: string,
     *   type: string,
     *   latitude: float,
     *   longitude: float,
     *   distance_km: float,
     *   address: string|null,
     *   phone: string|null,
     *   source: string
     * }>
     */
    public function nearby(float $latitude, float $longitude, ?int $radiusM = null, ?string $type = null): array
    {
        $radiusM = $radiusM ?? (int) config('jagara_health.faskes.default_radius_m', 5000);
        $maxRadius = (int) config('jagara_health.faskes.max_radius_m', 20000);
        $radiusM = max(500, min($radiusM, $maxRadius));
        $maxResults = (int) config('jagara_health.faskes.max_results', 30);
        $timeout = (int) config('jagara_health.faskes.http_timeout', 20);
        $url = (string) config('jagara_health.faskes.overpass_url');

        $filters = $this->overpassFilters($type);
        $query = "[out:json][timeout:25];(".$filters."(around:{$radiusM},{$latitude},{$longitude}););out center tags {$maxResults};";

        $response = Http::timeout($timeout)
            ->asForm()
            ->post($url, ['data' => $query]);

        if (! $response->successful()) {
            Log::warning('Faskes Overpass gagal', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);
            throw new RuntimeException('Gagal mengambil data faskes terdekat. Coba lagi sebentar.');
        }

        $elements = $response->json('elements') ?? [];
        if (! is_array($elements)) {
            return [];
        }

        $items = [];
        foreach ($elements as $el) {
            if (! is_array($el)) {
                continue;
            }
            $lat = $el['lat'] ?? $el['center']['lat'] ?? null;
            $lon = $el['lon'] ?? $el['center']['lon'] ?? null;
            if ($lat === null || $lon === null) {
                continue;
            }
            $tags = is_array($el['tags'] ?? null) ? $el['tags'] : [];
            $name = $tags['name'] ?? $tags['official_name'] ?? 'Fasilitas kesehatan';
            $mappedType = $this->mapType($tags);
            if ($type !== null && $type !== '' && $mappedType !== $type) {
                continue;
            }

            $distance = Haversine::distanceKm($latitude, $longitude, (float) $lat, (float) $lon);
            $items[] = [
                'id' => (string) (($el['type'] ?? 'n').'/'.($el['id'] ?? uniqid('f', true))),
                'name' => (string) $name,
                'type' => $mappedType,
                'latitude' => (float) $lat,
                'longitude' => (float) $lon,
                'distance_km' => round($distance, 2),
                'address' => $this->formatAddress($tags),
                'phone' => $tags['phone'] ?? $tags['contact:phone'] ?? null,
                'source' => 'OpenStreetMap',
            ];
        }

        usort($items, static fn ($a, $b) => $a['distance_km'] <=> $b['distance_km']);

        return array_slice($items, 0, $maxResults);
    }

    private function overpassFilters(?string $type): string
    {
        $nodes = [
            'node["amenity"="hospital"]',
            'node["amenity"="clinic"]',
            'node["amenity"="doctors"]',
            'node["amenity"="dentist"]',
            'node["healthcare"="hospital"]',
            'node["healthcare"="clinic"]',
            'node["healthcare"="centre"]',
            'way["amenity"="hospital"]',
            'way["amenity"="clinic"]',
            'way["amenity"="doctors"]',
            'way["healthcare"="hospital"]',
            'way["healthcare"="clinic"]',
        ];

        if ($type === 'hospital') {
            $nodes = [
                'node["amenity"="hospital"]',
                'node["healthcare"="hospital"]',
                'way["amenity"="hospital"]',
                'way["healthcare"="hospital"]',
            ];
        } elseif ($type === 'clinic') {
            $nodes = [
                'node["amenity"="clinic"]',
                'node["amenity"="doctors"]',
                'node["healthcare"="clinic"]',
                'node["healthcare"="centre"]',
                'way["amenity"="clinic"]',
                'way["amenity"="doctors"]',
            ];
        } elseif ($type === 'puskesmas') {
            // OSM jarang punya tag puskesmas khusus; cari nama/clinic + keyword di server filter.
            $nodes = [
                'node["amenity"="clinic"]',
                'node["healthcare"="centre"]',
                'node["amenity"="doctors"]',
                'way["amenity"="clinic"]',
                'way["healthcare"="centre"]',
            ];
        }

        return implode('', $nodes);
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private function mapType(array $tags): string
    {
        $amenity = strtolower((string) ($tags['amenity'] ?? ''));
        $healthcare = strtolower((string) ($tags['healthcare'] ?? ''));
        $name = strtolower((string) ($tags['name'] ?? ''));

        if (str_contains($name, 'puskesmas') || str_contains($name, 'pustu')) {
            return 'puskesmas';
        }
        if ($amenity === 'hospital' || $healthcare === 'hospital') {
            return 'hospital';
        }
        if ($amenity === 'clinic' || $amenity === 'doctors' || in_array($healthcare, ['clinic', 'centre', 'doctor'], true)) {
            return 'clinic';
        }
        if ($amenity === 'dentist' || $healthcare === 'dentist') {
            return 'dentist';
        }

        return 'other';
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private function formatAddress(array $tags): ?string
    {
        $parts = array_filter([
            $tags['addr:street'] ?? null,
            $tags['addr:housenumber'] ?? null,
            $tags['addr:village'] ?? $tags['addr:suburb'] ?? null,
            $tags['addr:city'] ?? null,
        ]);

        if ($parts === []) {
            return isset($tags['addr:full']) ? (string) $tags['addr:full'] : null;
        }

        return implode(', ', $parts);
    }
}
