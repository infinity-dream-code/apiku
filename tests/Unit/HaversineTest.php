<?php

namespace Tests\Unit;

use App\Services\Location\Haversine;
use PHPUnit\Framework\TestCase;

class HaversineTest extends TestCase
{
    public function test_distance_between_known_points(): void
    {
        // Jakarta (-6.2088, 106.8456) → Bandung (-6.9175, 107.6191) ~115-120 km
        $distance = Haversine::distanceKm(-6.2088, 106.8456, -6.9175, 107.6191);

        $this->assertGreaterThan(110, $distance);
        $this->assertLessThan(130, $distance);
    }

    public function test_zero_distance_for_same_point(): void
    {
        $this->assertSame(0.0, Haversine::distanceKm(-8.54, 116.04, -8.54, 116.04));
    }
}
