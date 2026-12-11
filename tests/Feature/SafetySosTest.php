<?php

namespace Tests\Feature;

use App\Jobs\NotifyEmergencyContactsJob;
use App\Models\EarthquakeEvent;
use App\Models\EmergencyContact;
use App\Models\SosReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SafetySosTest extends TestCase
{
    use RefreshDatabase;

    public function test_emergency_contacts_crud(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->postJson('/api/v1/emergency-contacts', [
            'name' => 'Ibu Sari',
            'phone' => '081298765432',
            'relationship' => 'ibu',
            'is_primary' => true,
        ], $headers)
            ->assertCreated()
            ->assertJsonPath('data.name', 'Ibu Sari');

        $id = EmergencyContact::first()->id;

        $this->getJson('/api/v1/emergency-contacts', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.phone', '081298765432');

        $this->putJson('/api/v1/emergency-contacts/'.$id, [
            'name' => 'Ibu Sari Updated',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.name', 'Ibu Sari Updated');

        $this->deleteJson('/api/v1/emergency-contacts/'.$id, [], $headers)
            ->assertOk();

        $this->assertDatabaseCount('emergency_contacts', 0);
    }

    public function test_safety_confirmation_aman_does_not_notify_contacts(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $event = EarthquakeEvent::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->postJson('/api/v1/safety-confirmations', [
            'earthquake_event_id' => $event->id,
            'status' => 'AMAN',
            'latitude' => -8.58,
            'longitude' => 116.10,
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'AMAN');

        Queue::assertNotPushed(NotifyEmergencyContactsJob::class);

        $this->getJson('/api/v1/safety-confirmations?earthquake_event_id='.$event->id, [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'AMAN');
    }

    public function test_butuh_bantuan_dispatches_emergency_notification_job(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $event = EarthquakeEvent::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->postJson('/api/v1/safety-confirmations', [
            'earthquake_event_id' => $event->id,
            'status' => 'BUTUH_BANTUAN',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'BUTUH_BANTUAN');

        Queue::assertPushed(NotifyEmergencyContactsJob::class);
    }

    public function test_unanswered_safety_status_defaults_to_belum_merespons(): void
    {
        $user = User::factory()->create();
        $event = EarthquakeEvent::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->getJson('/api/v1/safety-confirmations?earthquake_event_id='.$event->id, [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'BELUM_MERESPONS')
            ->assertJsonPath('data.responded_at', null);
    }

    public function test_sos_creates_report_and_notifies_contacts_via_fonnte(): void
    {
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true, 'detail' => 'success'], 200),
        ]);

        $user = User::factory()->create(['name' => 'Budi', 'phone' => '081234567890']);
        EmergencyContact::create([
            'user_id' => $user->id,
            'name' => 'Ibu Sari',
            'phone' => '081298765432',
            'notify_on_sos' => true,
            'notify_on_need_help' => true,
        ]);

        $token = $user->createToken('test')->plainTextToken;

        $response = $this->postJson('/api/v1/sos', [
            'trigger_type' => 'manual',
            'latitude' => -8.58,
            'longitude' => 116.10,
            'location_accuracy_m' => 10,
            'message' => 'Terjebak',
        ], [
            'Authorization' => 'Bearer '.$token,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'notifying');

        $reportId = $response->json('data.id');
        $this->assertDatabaseHas('sos_reports', [
            'id' => $reportId,
            'user_id' => $user->id,
            'trigger_type' => 'manual',
        ]);

        // Process queued jobs synchronously for this test path:
        // postJson with QUEUE_CONNECTION=sync in phpunit means jobs run immediately.
        $this->assertDatabaseHas('emergency_notification_logs', [
            'sos_report_id' => $reportId,
            'target_phone' => '081298765432',
            'status' => 'sent',
            'channel' => 'fonnte',
        ]);

        $this->assertDatabaseHas('sos_reports', [
            'id' => $reportId,
            'status' => SosReport::STATUS_NOTIFIED,
        ]);

        $this->getJson('/api/v1/sos/'.$reportId, [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.emergency_notifications.0.status', 'sent');
    }

    public function test_sos_is_ownership_scoped(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $report = SosReport::create([
            'user_id' => $owner->id,
            'trigger_type' => 'manual',
            'status' => SosReport::STATUS_RECEIVED,
            'latitude' => -8.5,
            'longitude' => 116.0,
            'reported_at' => now(),
        ]);

        $token = $other->createToken('test')->plainTextToken;

        $this->getJson('/api/v1/sos/'.$report->id, [
            'Authorization' => 'Bearer '.$token,
        ])->assertNotFound();
    }
}
