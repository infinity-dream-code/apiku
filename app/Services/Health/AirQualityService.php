<?php

namespace App\Services\Health;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class AirQualityService
{
    /**
     * @return array{
     *   latitude: float,
     *   longitude: float,
     *   aqi_us: int|null,
     *   category: string,
     *   color: string,
     *   advice: string,
     *   pm2_5: float|null,
     *   pm10: float|null,
     *   observed_at: string|null,
     *   source: string,
     *   disclaimer: string
     * }
     */
    public function current(float $latitude, float $longitude): array
    {
        $base = rtrim((string) config('jagara_health.air_quality.base_url'), '/');
        $timeout = (int) config('jagara_health.air_quality.http_timeout', 10);

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->get($base, [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'current' => 'us_aqi,pm2_5,pm10',
                'timezone' => 'Asia/Jakarta',
            ]);

        if (! $response->successful()) {
            Log::warning('Air quality fetch gagal', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new RuntimeException('Gagal mengambil data kualitas udara. Coba lagi sebentar.');
        }

        $current = $response->json('current') ?? [];
        $aqi = isset($current['us_aqi']) ? (int) $current['us_aqi'] : null;
        $meta = $this->categoryForAqi($aqi);

        return [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'aqi_us' => $aqi,
            'category' => $meta['category'],
            'color' => $meta['color'],
            'advice' => $meta['advice'],
            'pm2_5' => isset($current['pm2_5']) ? (float) $current['pm2_5'] : null,
            'pm10' => isset($current['pm10']) ? (float) $current['pm10'] : null,
            'observed_at' => $current['time'] ?? null,
            'source' => 'Open-Meteo Air Quality',
            'disclaimer' => 'Perkiraan kualitas udara. Bukan pengganti peringatan resmi BMKG/KLHK.',
        ];
    }

    /**
     * @return array{category: string, color: string, advice: string}
     */
    public function categoryForAqi(?int $aqi): array
    {
        if ($aqi === null) {
            return [
                'category' => 'Tidak tersedia',
                'color' => '#94A3B8',
                'advice' => 'Data udara belum tersedia untuk lokasi ini.',
            ];
        }

        return match (true) {
            $aqi <= 50 => [
                'category' => 'Baik',
                'color' => '#22C55E',
                'advice' => 'Aman untuk olahraga di luar ruangan.',
            ],
            $aqi <= 100 => [
                'category' => 'Sedang',
                'color' => '#EAB308',
                'advice' => 'Olahraga luar masih boleh; kurangi intensitas jika sensitif.',
            ],
            $aqi <= 150 => [
                'category' => 'Tidak sehat (sensitif)',
                'color' => '#F97316',
                'advice' => 'Lebih aman olahraga di dalam ruangan jika Anda rentan.',
            ],
            $aqi <= 200 => [
                'category' => 'Tidak sehat',
                'color' => '#EF4444',
                'advice' => 'Hindari olahraga berat di luar. Pertimbangkan olahraga indoor.',
            ],
            $aqi <= 300 => [
                'category' => 'Sangat tidak sehat',
                'color' => '#A855F7',
                'advice' => 'Hindari aktivitas luar ruangan. Tetap di dalam jika memungkinkan.',
            ],
            default => [
                'category' => 'Berbahaya',
                'color' => '#7F1D1D',
                'advice' => 'Hindari keluar rumah. Prioritaskan kesehatan pernapasan.',
            ],
        };
    }
}
