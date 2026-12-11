<?php

namespace App\Services\Location;

use App\Models\EarthquakeEvent;
use App\Models\User;
use Illuminate\Support\Collection;

class LocationMatcherService
{
    /**
     * Find users who should receive an alert for this earthquake.
     * Never broadcasts to all users — only those with known location inside radius.
     *
     * @return Collection<int, array{user: User, distance_km: float, match_type: string}>
     */
    public function matchUsers(EarthquakeEvent $event): Collection
    {
        $radiusKm = $this->radiusForMagnitude((float) $event->magnitude);
        $degreeDelta = $radiusKm / 111.0;

        $query = User::query()
            ->where('is_active', true)
            ->whereNotNull('last_known_latitude')
            ->whereNotNull('last_known_longitude')
            ->whereNotNull('last_location_at')
            ->whereBetween('last_known_latitude', [
                $event->latitude - $degreeDelta,
                $event->latitude + $degreeDelta,
            ])
            ->whereBetween('last_known_longitude', [
                $event->longitude - $degreeDelta,
                $event->longitude + $degreeDelta,
            ]);

        $maxAgeHours = (int) config('selamet.location_max_age_hours', 24);
        if ($maxAgeHours > 0) {
            $query->where('last_location_at', '>=', now()->subHours($maxAgeHours));
        }

        $candidates = $query->get();

        $hasFelt = filled($event->felt);

        return $candidates
            ->map(function (User $user) use ($event, $radiusKm, $hasFelt) {
                $distance = Haversine::distanceKm(
                    (float) $event->latitude,
                    (float) $event->longitude,
                    (float) $user->last_known_latitude,
                    (float) $user->last_known_longitude,
                );

                if ($distance > $radiusKm) {
                    return null;
                }

                return [
                    'user' => $user,
                    'distance_km' => $distance,
                    'match_type' => $hasFelt ? 'felt_region' : 'epicenter_proximity',
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * Radius estimasi berdasarkan magnitude.
     * Hasil proximity adalah estimasi kedekatan, bukan kepastian tingkat bahaya.
     */
    public function radiusForMagnitude(float $magnitude): float
    {
        $base = (float) config('bmkg.proximity_radius_km', 200);

        return match (true) {
            $magnitude >= 7.0 => max($base, 500.0),
            $magnitude >= 6.0 => max($base, 400.0),
            $magnitude >= 5.0 => max($base, 300.0),
            $magnitude >= 4.0 => max($base * 0.75, 150.0),
            default => max($base * 0.5, 100.0),
        };
    }
}
