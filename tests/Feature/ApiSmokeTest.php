<?php

namespace Tests\Feature;

use App\Models\EarthquakeEvent;
use App\Models\EmergencyContact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ApiSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_api_returns_json_401_not_500(): void
    {
        // Tanpa Accept: application/json (mirip beberapa client / Swagger).
        $this->get('/api/v1/earthquakes/latest')
            ->assertUnauthorized()
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_all_authenticated_endpoints_smoke(): void
    {
        Queue::fake();
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true], 200),
        ]);

        $user = User::factory()->create([
            'email' => 'smoke@selamet.test',
            'password' => 'Password123!',
            'last_known_latitude' => -8.58,
            'last_known_longitude' => 116.10,
        ]);

        $event = EarthquakeEvent::factory()->create([
            'latitude' => -8.54,
            'longitude' => 116.04,
            'magnitude' => 4.2,
        ]);

        $token = $user->createToken('smoke')->plainTextToken;
        $auth = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];

        $this->getJson('/api/v1/auth/me', $auth)->assertOk()->assertJsonPath('success', true);
        $this->getJson('/api/v1/earthquakes/latest', $auth)->assertOk();
        $this->getJson('/api/v1/earthquakes', $auth)->assertOk();
        $this->getJson('/api/v1/earthquakes/'.$event->id, $auth)->assertOk();

        $this->postJson('/api/v1/locations', [
            'latitude' => -8.58,
            'longitude' => 116.10,
            'accuracy_m' => 8,
        ], $auth)->assertOk();

        $this->getJson('/api/v1/locations/latest', $auth)->assertOk();

        $this->postJson('/api/v1/device-tokens', [
            'token' => 'smoke-fcm-token',
            'platform' => 'android',
        ], $auth)->assertOk();

        $this->deleteJson('/api/v1/device-tokens', [
            'token' => 'smoke-fcm-token',
        ], $auth)->assertOk();

        $contact = $this->postJson('/api/v1/emergency-contacts', [
            'name' => 'Kontak Smoke',
            'phone' => '081299988877',
            'is_primary' => true,
        ], $auth)->assertCreated();

        $contactId = $contact->json('data.id');

        $this->getJson('/api/v1/emergency-contacts', $auth)->assertOk();
        $this->putJson('/api/v1/emergency-contacts/'.$contactId, [
            'name' => 'Kontak Smoke 2',
        ], $auth)->assertOk();

        $this->getJson('/api/v1/safety-confirmations?earthquake_event_id='.$event->id, $auth)
            ->assertOk()
            ->assertJsonPath('data.status', 'BELUM_MERESPONS');

        $this->postJson('/api/v1/safety-confirmations', [
            'earthquake_event_id' => $event->id,
            'status' => 'AMAN',
        ], $auth)->assertOk();

        $sos = $this->postJson('/api/v1/sos', [
            'trigger_type' => 'manual',
            'latitude' => -8.58,
            'longitude' => 116.10,
            'message' => 'smoke test',
        ], $auth)->assertCreated();

        $sosId = $sos->json('data.id');
        $this->getJson('/api/v1/sos', $auth)->assertOk();
        $this->getJson('/api/v1/sos/'.$sosId, $auth)->assertOk();

        $this->deleteJson('/api/v1/emergency-contacts/'.$contactId, [], $auth)->assertOk();

        $this->getJson('/api/v1/docs/openapi.json')->assertOk()->assertJsonPath('info.title', 'SELAMET API');
        $this->get('/api/v1/docs')->assertOk();
    }

    public function test_public_auth_endpoints(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Smoke User',
            'email' => 'smoke2@selamet.test',
            'phone' => '081200011122',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertCreated()->assertJsonStructure(['data' => ['token']]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'smoke2@selamet.test',
            'password' => 'Password123!',
        ])->assertOk()->assertJsonStructure(['data' => ['token']]);
    }
}
