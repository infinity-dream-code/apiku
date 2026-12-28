<?php

namespace App\Services\Location;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class PlaceNameService
{
    /** Nama desa/kelurahan + kecamatan dari koordinat. */
    public function resolve(float $latitude, float $longitude): ?string
    {
        if (! config('selamet.place_name.enabled', true)) {
            return null;
        }

        $key = 'place:'.round($latitude, 3).':'.round($longitude, 3);
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached !== '' ? $cached : null;
        }

        try {
            $response = Http::timeout((int) config('selamet.place_name.timeout', 4))
                ->withHeaders(['User-Agent' => 'SELAMET-api/1.0'])
                ->acceptJson()
                ->get((string) config('selamet.place_name.url'), [
                    'format' => 'jsonv2',
                    'lat' => $latitude,
                    'lon' => $longitude,
                    'zoom' => 16,
                    'addressdetails' => 1,
                    'accept-language' => 'id',
                ]);

            $address = $response->successful() ? $response->json('address') : null;
            $name = is_array($address) ? $this->format($address) : null;
        } catch (Throwable) {
            $name = null;
        }

        Cache::put($key, $name ?? '', $name ? now()->addDays(7) : now()->addMinutes(5));

        return $name;
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private function format(array $address): ?string
    {
        $pick = static function (array $keys) use ($address): ?string {
            foreach ($keys as $k) {
                $v = trim((string) ($address[$k] ?? ''));
                if ($v !== '') {
                    return $v;
                }
            }

            return null;
        };

        $village = $pick(['village', 'suburb', 'hamlet', 'quarter', 'town']);
        $district = $pick(['city_district', 'municipality', 'district']);
        $city = $pick(['county', 'city', 'regency']);

        $primary = $village ?? $district ?? $city;
        if ($primary === null) {
            return null;
        }

        foreach ([$district, $city] as $secondary) {
            if ($secondary !== null && mb_strtolower($secondary) !== mb_strtolower($primary)) {
                return $primary.', '.$secondary;
            }
        }

        return $primary;
    }
}
