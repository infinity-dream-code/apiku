<?php

namespace Tests\Feature;

use App\Models\EarthquakeEvent;
use App\Models\EarthquakeNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoEarthquakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_status_endpoint(): void
    {
        config(['selamet.demo.enabled' => true]);

        $user = User::factory()->create();
        $token = $user->createToken('t')->plainTextToken;

        $this->getJson('/api/v1/demo/status', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.modes.0', 'near_me');
    }

    public function test_simulate_near_me_creates_event_and_matches_user(): void
    {
        config(['selamet.demo.enabled' => true]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2088,
            'last_known_longitude' => 106.8456,
        ]);
        // User lain dekat lokasi — tidak boleh ikut match demo.
        $other = User::factory()->create([
            'last_known_latitude' => -6.2090,
            'last_known_longitude' => 106.8460,
            'last_location_at' => now(),
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $response = $this->postJson('/api/v1/demo/earthquakes', [
            'mode' => 'near_me',
            'magnitude' => 5.2,
            'offset_km' => 10,
            'sync' => true,
        ], [
            'Authorization' => 'Bearer '.$token,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.demo', true)
            ->assertJsonPath('data.mode', 'near_me');

        $eventId = $response->json('data.earthquake.id');
        $this->assertNotNull($eventId);
        $this->assertDatabaseHas('earthquake_events', [
            'id' => $eventId,
            'source_feed' => 'demo',
        ]);

        $this->assertDatabaseHas('safety_confirmations', [
            'user_id' => $user->id,
            'earthquake_event_id' => $eventId,
            'status' => 'BELUM_MERESPONS',
        ]);
        $this->assertDatabaseMissing('safety_confirmations', [
            'user_id' => $other->id,
            'earthquake_event_id' => $eventId,
        ]);

        $this->assertTrue(
            EarthquakeNotification::query()
                ->where('user_id', $user->id)
                ->where('earthquake_event_id', $eventId)
                ->exists()
        );
        $this->assertFalse(
            EarthquakeNotification::query()
                ->where('user_id', $other->id)
                ->where('earthquake_event_id', $eventId)
                ->exists()
        );
    }

    public function test_clone_latest_relocates_near_user(): void
    {
        config(['selamet.demo.enabled' => true]);

        EarthquakeEvent::factory()->create([
            'latitude' => -8.5,
            'longitude' => 116.0,
            'magnitude' => 6.1,
            'region' => 'Gempa asli jauh',
            'source_feed' => 'autogempa',
            'felt' => 'III Mataram',
        ]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2088,
            'last_known_longitude' => 106.8456,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->postJson('/api/v1/demo/earthquakes', [
            'mode' => 'clone_latest',
            'offset_km' => 12,
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertCreated()
            ->assertJsonPath('data.mode', 'clone_latest')
            ->assertJsonPath('data.earthquake.source_feed', 'demo');
    }

    public function test_demo_disabled_returns_403(): void
    {
        config(['selamet.demo.enabled' => false]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2,
            'last_known_longitude' => 106.8,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->postJson('/api/v1/demo/earthquakes', [
            'mode' => 'near_me',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])->assertForbidden();
    }
}
