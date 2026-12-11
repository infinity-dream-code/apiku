<?php

namespace Database\Factories;

use App\Models\EarthquakeEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EarthquakeEvent>
 */
class EarthquakeEventFactory extends Factory
{
    protected $model = EarthquakeEvent::class;

    public function definition(): array
    {
        $latitude = fake()->latitude(-11, 6);
        $longitude = fake()->longitude(95, 141);
        $magnitude = fake()->randomFloat(1, 2.5, 7.5);
        $depthKm = fake()->randomFloat(1, 5, 100);
        $datetime = fake()->dateTimeBetween('-7 days', 'now');
        $iso = $datetime->format('Y-m-d\TH:i:sP');

        $fingerprint = hash('sha256', implode('|', [
            \Carbon\Carbon::parse($iso)->utc()->toIso8601String(),
            number_format(round($latitude, 2), 2, '.', ''),
            number_format(round($longitude, 2), 2, '.', ''),
            number_format($magnitude, 1, '.', ''),
            number_format($depthKm, 1, '.', ''),
        ]));

        return [
            'fingerprint' => $fingerprint,
            'bmkg_datetime' => $datetime,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'magnitude' => $magnitude,
            'depth_km' => $depthKm,
            'region' => 'Pusat gempa berada di '.fake()->city(),
            'potency' => 'Tidak berpotensi tsunami',
            'felt' => null,
            'shakemap_file' => null,
            'shakemap_url' => null,
            'source_feed' => 'autogempa',
            'raw_payload' => [],
            'first_seen_at' => now(),
            'last_updated_at' => now(),
        ];
    }
}
