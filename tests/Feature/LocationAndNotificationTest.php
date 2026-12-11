<?php

namespace Tests\Feature;

use App\Jobs\MatchUsersForEarthquakeJob;
use App\Jobs\SendEarthquakeFcmNotificationJob;
use App\Models\DeviceToken;
use App\Models\EarthquakeEvent;
use App\Models\EarthquakeNotification;
use App\Models\User;
use App\Services\Location\LocationMatcherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LocationAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_and_read_location(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->postJson('/api/v1/locations', [
            'latitude' => -8.58,
            'longitude' => 116.10,
            'accuracy_m' => 12.5,
            'recorded_at' => '2026-12-10T11:00:00+00:00',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.latitude', -8.58);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'last_known_latitude' => -8.58,
            'last_known_longitude' => 116.10,
        ]);

        $this->getJson('/api/v1/locations/latest', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.longitude', 116.10);
    }

    public function test_user_can_register_device_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->postJson('/api/v1/device-tokens', [
            'token' => 'fcm-token-abc-123',
            'platform' => 'android',
            'device_name' => 'Pixel 8',
            'app_version' => '1.0.0',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token' => 'fcm-token-abc-123',
            'is_active' => true,
        ]);
    }

    public function test_matcher_only_selects_nearby_users(): void
    {
        $near = User::factory()->create([
            'last_known_latitude' => -8.58,
            'last_known_longitude' => 116.10,
            'last_location_at' => now(),
        ]);
        $far = User::factory()->create([
            'last_known_latitude' => -6.20,
            'last_known_longitude' => 106.82,
            'last_location_at' => now(),
        ]);
        User::factory()->create([
            'last_known_latitude' => null,
            'last_known_longitude' => null,
        ]);

        $event = EarthquakeEvent::factory()->create([
            'latitude' => -8.54,
            'longitude' => 116.04,
            'magnitude' => 3.6,
            'felt' => 'III Kota Mataram',
        ]);

        $matches = app(LocationMatcherService::class)->matchUsers($event);
        $ids = $matches->pluck('user.id')->all();

        $this->assertContains($near->id, $ids);
        $this->assertNotContains($far->id, $ids);
        $this->assertSame('felt_region', $matches->firstWhere('user.id', $near->id)['match_type']);
    }

    public function test_matcher_skips_stale_location(): void
    {
        config(['selamet.location_max_age_hours' => 24]);

        $fresh = User::factory()->create([
            'last_known_latitude' => -8.58,
            'last_known_longitude' => 116.10,
            'last_location_at' => now()->subHours(2),
        ]);
        $stale = User::factory()->create([
            'last_known_latitude' => -8.58,
            'last_known_longitude' => 116.10,
            'last_location_at' => now()->subHours(48),
        ]);
        $neverUpdated = User::factory()->create([
            'last_known_latitude' => -8.58,
            'last_known_longitude' => 116.10,
            'last_location_at' => null,
        ]);

        $event = EarthquakeEvent::factory()->create([
            'latitude' => -8.54,
            'longitude' => 116.04,
            'magnitude' => 3.6,
        ]);

        $ids = app(LocationMatcherService::class)->matchUsers($event)->pluck('user.id')->all();

        $this->assertContains($fresh->id, $ids);
        $this->assertNotContains($stale->id, $ids);
        $this->assertNotContains($neverUpdated->id, $ids);
    }

    public function test_match_job_creates_notification_once_and_dispatches_fcm_job(): void
    {
        Queue::fake();

        $user = User::factory()->create([
            'last_known_latitude' => -8.58,
            'last_known_longitude' => 116.10,
            'last_location_at' => now(),
        ]);

        DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'fcm-token-xyz',
            'platform' => 'android',
            'is_active' => true,
        ]);

        $event = EarthquakeEvent::factory()->create([
            'latitude' => -8.54,
            'longitude' => 116.04,
            'magnitude' => 3.6,
            'felt' => null,
        ]);

        (new MatchUsersForEarthquakeJob($event->id))->handle(
            app(LocationMatcherService::class),
            app(\App\Services\Notification\EarthquakeNotificationService::class),
            app(\App\Services\Safety\SafetyConfirmationService::class),
        );

        $this->assertDatabaseCount('earthquake_notifications', 1);
        $this->assertDatabaseHas('earthquake_notifications', [
            'user_id' => $user->id,
            'earthquake_event_id' => $event->id,
            'status' => 'pending',
            'match_type' => 'epicenter_proximity',
        ]);
        $this->assertDatabaseHas('safety_confirmations', [
            'user_id' => $user->id,
            'earthquake_event_id' => $event->id,
            'status' => 'BELUM_MERESPONS',
        ]);

        Queue::assertPushed(SendEarthquakeFcmNotificationJob::class);

        // Second run must not create duplicate notification.
        (new MatchUsersForEarthquakeJob($event->id))->handle(
            app(LocationMatcherService::class),
            app(\App\Services\Notification\EarthquakeNotificationService::class),
            app(\App\Services\Safety\SafetyConfirmationService::class),
        );

        $this->assertDatabaseCount('earthquake_notifications', 1);
        $this->assertSame(1, EarthquakeNotification::count());
    }
}
