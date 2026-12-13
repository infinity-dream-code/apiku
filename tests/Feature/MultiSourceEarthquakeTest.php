<?php

namespace Tests\Feature;

use App\Models\EarthquakeEvent;
use App\Models\EarthquakeObservation;
use App\Models\User;
use App\Services\Bmkg\EarthquakePollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MultiSourceEarthquakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_inatews_and_opendata_reconcile_to_one_event_via_official_id(): void
    {
        Http::fake([
            'bmkg-content-inatews.storage.googleapis.com/datagempa.json' => Http::response([
                'identifier' => 'Indonesia-InaTEWS-20261212182316',
                'status' => 'Actual',
                'info' => [
                    'date' => '12-12-26',
                    'time' => '18:20:37 WIB',
                    'point' => ['coordinates' => '126.81,3.00'],
                    'magnitude' => '5.4',
                    'depth' => '10 Km',
                    'area' => '111 km Tenggara MELONGUANE-SULUT',
                    'eventid' => '20261212182316',
                    'potential' => 'tidak berpotensi TSUNAMI',
                    'headline' => 'Info Gempa Mag:5.4',
                    'description' => 'Telah terjadi gempabumi mag:5.4',
                    'shakemap' => '20261212182316.mmi.jpg',
                ],
            ], 200),
            'data.bmkg.go.id/DataMKG/TEWS/autogempa.json' => Http::response([
                'Infogempa' => [
                    'gempa' => [
                        'Tanggal' => '12 Des 2026',
                        'Jam' => '18:20:37 WIB',
                        'DateTime' => '2026-12-12T11:20:37+00:00',
                        'Coordinates' => '3.00,126.81',
                        'Magnitude' => '5.4',
                        'Kedalaman' => '10 km',
                        'Wilayah' => '111 km Tenggara MELONGUANE-SULUT',
                        'Potensi' => 'Tidak berpotensi tsunami',
                        'Dirasakan' => '',
                        'Shakemap' => '20261212182316.mmi.jpg',
                    ],
                ],
            ], 200),
        ]);

        $service = app(EarthquakePollService::class);

        $first = $service->poll(['datagempa'], true);
        $this->assertSame(1, $first['created']);

        $second = $service->poll(['autogempa'], true);
        $this->assertSame(0, $second['created']);

        $this->assertDatabaseCount('earthquake_events', 1);
        $this->assertDatabaseCount('earthquake_observations', 2);

        $event = EarthquakeEvent::first();
        $this->assertContains('20261212182316', $event->official_event_ids ?? []);
        $this->assertArrayHasKey('datagempa', $event->parameter_variants ?? []);
        $this->assertArrayHasKey('autogempa', $event->parameter_variants ?? []);
        $this->assertSame('confirmed', $event->alert_status);
    }

    public function test_parameter_update_does_not_renotify(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'Infogempa' => [
                        'gempa' => [
                            'DateTime' => '2026-12-12T11:20:37+00:00',
                            'Coordinates' => '3.00,126.81',
                            'Magnitude' => '5.4',
                            'Kedalaman' => '10 km',
                            'Wilayah' => '111 km Tenggara MELONGUANE-SULUT',
                            'Potensi' => 'Tidak berpotensi tsunami',
                            'Dirasakan' => '',
                            'Shakemap' => '20261212182316.mmi.jpg',
                        ],
                    ],
                ], 200)
                ->push([
                    'Infogempa' => [
                        'gempa' => [
                            'DateTime' => '2026-12-12T11:20:37+00:00',
                            'Coordinates' => '3.00,126.81',
                            'Magnitude' => '5.4',
                            'Kedalaman' => '10 km',
                            'Wilayah' => '111 km Tenggara MELONGUANE-SULUT',
                            'Potensi' => 'Tidak berpotensi tsunami',
                            'Dirasakan' => 'III Melonguane',
                            'Shakemap' => '20261212182316.mmi.jpg',
                        ],
                    ],
                ], 200),
        ]);

        $service = app(EarthquakePollService::class);

        $first = $service->poll(['autogempa'], true);
        $this->assertNotEmpty($first['notify_ids']);

        $second = $service->poll(['autogempa'], true);
        $this->assertSame([], $second['notify_ids']);
        $this->assertDatabaseCount('earthquake_events', 1);

        $event = EarthquakeEvent::first();
        $this->assertSame('III Melonguane', $event->felt);
        $this->assertNotNull($event->notified_at);
    }

    public function test_magnitude_below_three_is_stored_but_not_notified(): void
    {
        Http::fake([
            'bmkg-content-inatews.storage.googleapis.com/lastQL.json' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [[
                    'type' => 'Feature',
                    'properties' => [
                        'id' => 'bmg-small',
                        'time' => '2026-12-12 18:20:37.000000',
                        'mag' => '2.8',
                        'place' => 'Small quake',
                        'fase' => '1',
                        'status' => 'M',
                        'depth' => '10',
                    ],
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => ['126.81', '3.00', 1],
                    ],
                ]],
            ], 200),
        ]);

        $result = app(EarthquakePollService::class)->poll(['lastql'], true);

        $this->assertSame(1, $result['created']);
        $this->assertSame([], $result['notify_ids']);
        $this->assertDatabaseHas('earthquake_events', [
            'magnitude' => 2.8,
        ]);
        $this->assertNull(EarthquakeEvent::query()->where('magnitude', 2.8)->value('notified_at'));
    }

    public function test_one_failed_source_does_not_stop_others(): void
    {
        Http::fake([
            'bmkg-content-inatews.storage.googleapis.com/lastQL.json' => Http::response('down', 503),
            'data.bmkg.go.id/DataMKG/TEWS/autogempa.json' => Http::response([
                'Infogempa' => [
                    'gempa' => [
                        'DateTime' => '2026-12-12T11:20:37+00:00',
                        'Coordinates' => '3.00,126.81',
                        'Magnitude' => '5.4',
                        'Kedalaman' => '10 km',
                        'Wilayah' => '111 km Tenggara MELONGUANE-SULUT',
                        'Potensi' => 'Tidak berpotensi tsunami',
                        'Shakemap' => '20261212182316.mmi.jpg',
                    ],
                ],
            ], 200),
        ]);

        $result = app(EarthquakePollService::class)->poll(['lastql', 'autogempa'], true);

        $this->assertContains('autogempa', $result['feeds_ok']);
        $this->assertArrayHasKey('lastql', $result['feeds_failed']);
        $this->assertSame(1, $result['created']);
        $this->assertFalse($result['using_stale_cache']);
    }

    public function test_monitoring_endpoint_returns_source_health(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->getJson('/api/v1/monitoring/earthquake-sources', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.summary.total_sources', 6)
            ->assertJsonStructure([
                'data' => [
                    'sources',
                    'summary' => [
                        'healthy',
                        'down',
                        'unmatched_observations',
                    ],
                    'disclaimer',
                ],
            ]);
    }

    public function test_nearby_different_magnitude_not_merged(): void
    {
        Http::fake([
            'bmkg-content-inatews.storage.googleapis.com/lastQL.json' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [[
                    'type' => 'Feature',
                    'properties' => [
                        'id' => 'bmg-a',
                        'time' => '2026-12-12 18:20:37.000000',
                        'mag' => '3.0',
                        'place' => 'Near Melonguane',
                        'fase' => '1',
                        'status' => 'M',
                        'depth' => '10',
                    ],
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => ['126.81', '3.00', 1],
                    ],
                ]],
            ], 200),
            'data.bmkg.go.id/DataMKG/TEWS/autogempa.json' => Http::response([
                'Infogempa' => [
                    'gempa' => [
                        'DateTime' => '2026-12-12T11:20:37+00:00',
                        'Coordinates' => '3.00,126.81',
                        'Magnitude' => '5.4',
                        'Kedalaman' => '10 km',
                        'Wilayah' => '111 km Tenggara MELONGUANE-SULUT',
                        'Potensi' => 'Tidak berpotensi tsunami',
                        'Shakemap' => '20261212182316.mmi.jpg',
                    ],
                ],
            ], 200),
        ]);

        $service = app(EarthquakePollService::class);
        $service->poll(['lastql'], true);
        $service->poll(['autogempa'], true);

        $this->assertGreaterThanOrEqual(2, EarthquakeEvent::count());
        $this->assertSame(2, EarthquakeObservation::count());
    }
}
