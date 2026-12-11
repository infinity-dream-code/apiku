<?php

namespace App\Services\Location;

class Haversine
{
    private const EARTH_RADIUS_KM = 6371.0;

    public static function distanceKm(
        float $latFrom,
        float $lonFrom,
        float $latTo,
        float $lonTo
    ): float {
        $latFromRad = deg2rad($latFrom);
        $latToRad = deg2rad($latTo);
        $deltaLat = deg2rad($latTo - $latFrom);
        $deltaLon = deg2rad($lonTo - $lonFrom);

        $a = sin($deltaLat / 2) ** 2
            + cos($latFromRad) * cos($latToRad) * sin($deltaLon / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round(self::EARTH_RADIUS_KM * $c, 2);
    }
}
