<?php

namespace Tests\Feature;

use App\Models\EarthquakeEvent;
use App\Models\User;
use App\Services\Bmkg\EarthquakePollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BmkgPollTest extends TestCase
{
    use RefreshDatabase;

    private function fakeAutogempa(array $overrides = []): array
    {
        return [
            'Infogempa' => [
                'gempa' => array_merge([
                    'Tanggal' => '10 Des 2026',
                    'Jam' => '17:53:29 WIB',
                    'DateTime' => '2026-12-10T10:53:29+00:00',
                    'Coordinates' => '-8.54,116.04',
                    'Lintang' => '8.54 LS',
                    'Bujur' => '116.04 BT',
                    'Magnitude' => '3.6',
                    'Kedalaman' => '7 km',
                    'Wilayah' => 'Pusat gempa berada di laut 19 km barat laut Lombok Barat',
                    'Potensi' => 'Gempa ini dirasakan untuk diteruskan pada masyarakat',
                    'Dirasakan' => 'III Kota Mataram',
                    'Shakemap' => '20261210175329.mmi.jpg',
                ], $overrides),
            ],
        ];
    }

    public function test_poll_creates_earthquake_once_and_updates_same_fingerprint(): void
    {
        $updatedFelt = 'IV Kota Mataram , III Kab. Lombok Barat';

        Http::fake([
            '*' => Http::sequence()
                ->push($this->fakeAutogempa(), 200)
                ->push($this->fakeAutogempa([
                    'Dirasakan' => $updatedFelt,
                ]), 200),
        ]);

        /** @var EarthquakePollService $service */
        $service = app(EarthquakePollService::class);

        $first = $service->poll(['autogempa']);
        $this->assertSame(1, $first['created']);
        $this->assertDatabaseCount('earthquake_events', 1);

        $second = $service->poll(['autogempa']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(1, $second['updated']);
        $this->assertDatabaseCount('earthquake_events', 1);

        $event = EarthquakeEvent::first();
        $this->assertSame($updatedFelt, $event->felt);
    }

    public function test_failed_bmkg_response_does_not_create_events(): void
    {
        Http::fake([
            'data.bmkg.go.id/*' => Http::response('Service Unavailable', 503),
        ]);

        $result = app(EarthquakePollService::class)->poll(['autogempa']);

        $this->assertSame([], $result['feeds_ok']);
        $this->assertArrayHasKey('autogempa', $result['feeds_failed']);
        $this->assertDatabaseCount('earthquake_events', 0);
    }

    public function test_earthquake_api_endpoints(): void
    {
        $user = User::factory()->create();
        $event = EarthquakeEvent::factory()->create([
            'magnitude' => 5.1,
            'region' => 'Tes Gempa SELAMET',
        ]);

        $token = $user->createToken('test')->plainTextToken;

        $this->getJson('/api/v1/earthquakes/latest', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $event->id)
            ->assertJsonPath('data.attribution', 'BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)');

        $this->getJson('/api/v1/earthquakes?min_magnitude=5', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1);

        $this->getJson('/api/v1/earthquakes/'.$event->id, [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.region', 'Tes Gempa SELAMET');
    }
}
