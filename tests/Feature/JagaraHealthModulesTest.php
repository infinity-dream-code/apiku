<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JagaraHealthModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_air_quality_uses_user_location_and_open_meteo(): void
    {
        Http::fake([
            'air-quality-api.open-meteo.com/*' => Http::response([
                'current' => [
                    'time' => '2026-12-17T10:00',
                    'us_aqi' => 42,
                    'pm2_5' => 12.5,
                    'pm10' => 20.1,
                ],
            ]),
        ]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2,
            'last_known_longitude' => 106.8,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->getJson('/api/v1/air-quality', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.aqi_us', 42)
            ->assertJsonPath('data.category', 'Baik');
    }

    public function test_faskes_nearby_from_overpass(): void
    {
        Http::fake([
            'overpass-api.de/*' => Http::response([
                'elements' => [
                    [
                        'type' => 'node',
                        'id' => 1,
                        'lat' => -6.201,
                        'lon' => 106.801,
                        'tags' => [
                            'name' => 'RS Sehat',
                            'amenity' => 'hospital',
                        ],
                    ],
                ],
            ]),
        ]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2,
            'last_known_longitude' => 106.8,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->getJson('/api/v1/faskes/nearby?radius_m=3000', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.items.0.name', 'RS Sehat')
            ->assertJsonPath('data.items.0.type', 'hospital');
    }
}
