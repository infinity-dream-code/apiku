<?php

namespace App\Services\Demo;

use App\Jobs\MatchUsersForEarthquakeJob;
use App\Models\EarthquakeEvent;
use App\Models\User;
use App\Services\Bmkg\BmkgEarthquakeNormalizer;
use App\Services\Bmkg\Dto\NormalizedEarthquake;
use App\Services\Bmkg\EarthquakeIngestService;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DemoEarthquakeService
{
    public function __construct(
        private readonly EarthquakeIngestService $ingestService,
        private readonly BmkgEarthquakeNormalizer $normalizer,
    ) {
    }

    public function isEnabled(): bool
    {
        // Production selalu off, meski .env salah set.
        if (app()->environment('production')) {
            return false;
        }

        return (bool) config('selamet.demo.enabled', false);
    }

    /**
     * Buat gempa simulasi dekat lokasi user, lalu jalankan matching notifikasi.
     *
     * @param  array{
     *   mode?: string,
     *   magnitude?: float|int|string|null,
     *   offset_km?: float|int|string|null,
     *   depth_km?: float|int|string|null,
     *   latitude?: float|int|string|null,
     *   longitude?: float|int|string|null,
     *   sync?: bool
     * }  $options
     * @return array{event: EarthquakeEvent, mode: string, matched_near_user: bool}
     */
    public function simulateNearUser(User $user, array $options = []): array
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('Mode demo dimatikan. Set DEMO_MODE_ENABLED=true di .env');
        }

        $mode = $options['mode'] ?? 'near_me';
        $lat = isset($options['latitude']) ? (float) $options['latitude'] : $user->last_known_latitude;
        $lon = isset($options['longitude']) ? (float) $options['longitude'] : $user->last_known_longitude;

        if ($lat === null || $lon === null) {
            throw new RuntimeException('Lokasi user belum ada. Kirim lokasi dulu via POST /locations, atau isi latitude/longitude di body demo.');
        }

        // Refresh lokasi agar tidak ter-skip filter lokasi basi saat matching.
        $user->forceFill([
            'last_known_latitude' => $lat,
            'last_known_longitude' => $lon,
            'last_location_at' => now(),
        ])->save();

        $offsetKm = (float) ($options['offset_km'] ?? config('selamet.demo.default_offset_km', 15));
        $magnitude = (float) ($options['magnitude'] ?? config('selamet.demo.default_magnitude', 5.0));
        $depthKm = (float) ($options['depth_km'] ?? config('selamet.demo.default_depth_km', 10));

        [$epicenterLat, $epicenterLon] = $this->offsetCoordinates((float) $lat, (float) $lon, $offsetKm, 45);

        if ($mode === 'clone_latest') {
            $normalized = $this->buildFromLatestClone($epicenterLat, $epicenterLon, $magnitude, $depthKm);
        } else {
            $normalized = $this->buildSynthetic($epicenterLat, $epicenterLon, $magnitude, $depthKm);
        }

        $result = $this->ingestService->ingest($normalized);
        $event = $result['event'];

        Log::channel('bmkg')->info('Demo gempa dibuat', [
            'event_id' => $event->id,
            'user_id' => $user->id,
            'mode' => $mode,
            'offset_km' => $offsetKm,
        ]);

        // Hanya match user pemanggil — aman + ringan (bukan broadcast massal).
        $sync = (bool) ($options['sync'] ?? true);
        if ($sync) {
            MatchUsersForEarthquakeJob::dispatchSync($event->id, $user->id);
        } else {
            MatchUsersForEarthquakeJob::dispatch($event->id, $user->id);
        }

        return [
            'event' => $event->fresh(),
            'mode' => $mode === 'clone_latest' ? 'clone_latest' : 'near_me',
            'matched_near_user' => true,
        ];
    }

    private function buildSynthetic(
        float $latitude,
        float $longitude,
        float $magnitude,
        float $depthKm
    ): NormalizedEarthquake {
        $now = now()->utc();
        $datetime = $now->toIso8601String();
        $region = sprintf(
            '[DEMO] Pusat gempa simulasi dekat pengguna (%.4f, %.4f)',
            $latitude,
            $longitude
        );

        $fingerprint = $this->normalizer->fingerprint($datetime, $latitude, $longitude, $magnitude, $depthKm);
        // Pastikan unik tiap klik tombol demo.
        $fingerprint = hash('sha256', $fingerprint.'|demo|'.$now->format('YmdHisu').'|'.uniqid('', true));

        return new NormalizedEarthquake(
            fingerprint: $fingerprint,
            bmkgDatetime: $datetime,
            latitude: $latitude,
            longitude: $longitude,
            magnitude: $magnitude,
            depthKm: $depthKm,
            region: $region,
            potency: 'Simulasi — tidak berpotensi tsunami',
            felt: 'III Demo Wilayah Pengguna',
            shakemapFile: null,
            shakemapUrl: null,
            sourceFeed: 'demo',
            rawPayload: [
                'demo' => true,
                'Tanggal' => $now->timezone('Asia/Jakarta')->format('d M Y'),
                'Jam' => $now->timezone('Asia/Jakarta')->format('H:i:s').' WIB',
                'DateTime' => $datetime,
                'Coordinates' => $latitude.','.$longitude,
                'Magnitude' => (string) $magnitude,
                'Kedalaman' => $depthKm.' km',
                'Wilayah' => $region,
                'Potensi' => 'Simulasi — tidak berpotensi tsunami',
                'Dirasakan' => 'III Demo Wilayah Pengguna',
            ],
        );
    }

    private function buildFromLatestClone(
        float $latitude,
        float $longitude,
        float $magnitude,
        float $depthKm
    ): NormalizedEarthquake {
        $latest = EarthquakeEvent::query()
            ->where('source_feed', '!=', 'demo')
            ->orderByDesc('bmkg_datetime')
            ->orderByDesc('id')
            ->first();

        if ($latest === null) {
            return $this->buildSynthetic($latitude, $longitude, $magnitude, $depthKm);
        }

        $now = now()->utc();
        $datetime = $now->toIso8601String();
        $useMagnitude = $magnitude > 0 ? $magnitude : (float) $latest->magnitude;
        $useDepth = $depthKm > 0 ? $depthKm : (float) $latest->depth_km;
        $region = '[DEMO] Relokasi uji dari: '.$latest->region;

        $fingerprint = hash(
            'sha256',
            $this->normalizer->fingerprint($datetime, $latitude, $longitude, $useMagnitude, $useDepth)
            .'|clone|'.$latest->id.'|'.$now->format('YmdHisu')
        );

        return new NormalizedEarthquake(
            fingerprint: $fingerprint,
            bmkgDatetime: $datetime,
            latitude: $latitude,
            longitude: $longitude,
            magnitude: $useMagnitude,
            depthKm: $useDepth,
            region: $region,
            potency: $latest->potency ?: 'Simulasi — tidak berpotensi tsunami',
            felt: $latest->felt ?: 'III Demo Wilayah Pengguna',
            shakemapFile: null,
            shakemapUrl: null,
            sourceFeed: 'demo',
            rawPayload: [
                'demo' => true,
                'cloned_from_event_id' => $latest->id,
                'original_region' => $latest->region,
                'DateTime' => $datetime,
                'Coordinates' => $latitude.','.$longitude,
                'Magnitude' => (string) $useMagnitude,
                'Kedalaman' => $useDepth.' km',
                'Wilayah' => $region,
            ],
        );
    }

    /**
     * Geser koordinat ~offsetKm ke arah bearing derajat.
     *
     * @return array{0: float, 1: float}
     */
    private function offsetCoordinates(float $lat, float $lon, float $offsetKm, float $bearingDeg): array
    {
        if ($offsetKm <= 0) {
            return [$lat, $lon];
        }

        $earthRadius = 6371.0;
        $bearing = deg2rad($bearingDeg);
        $latRad = deg2rad($lat);
        $lonRad = deg2rad($lon);
        $angular = $offsetKm / $earthRadius;

        $newLat = asin(
            sin($latRad) * cos($angular) +
            cos($latRad) * sin($angular) * cos($bearing)
        );

        $newLon = $lonRad + atan2(
            sin($bearing) * sin($angular) * cos($latRad),
            cos($angular) - sin($latRad) * sin($newLat)
        );

        return [
            round(rad2deg($newLat), 7),
            round(rad2deg($newLon), 7),
        ];
    }
}
