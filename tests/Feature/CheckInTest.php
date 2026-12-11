<?php

namespace Tests\Feature;

use App\Jobs\NotifyEmergencyContactsJob;
use App\Jobs\SendCheckInFcmJob;
use App\Models\CheckIn;
use App\Models\DeviceToken;
use App\Models\EmergencyContact;
use App\Models\User;
use App\Services\CheckIn\CheckInService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CheckInTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_check_in_created_and_fcm_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create(['is_active' => true]);
        DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'token-checkin-1',
            'platform' => 'android',
            'is_active' => true,
        ]);

        $created = app(CheckInService::class)->createDailyForActiveUsers();

        $this->assertSame(1, $created);
        $this->assertDatabaseHas('check_ins', [
            'user_id' => $user->id,
            'status' => CheckIn::STATUS_PENDING,
        ]);
        Queue::assertPushed(SendCheckInFcmJob::class);
    }

    public function test_user_can_respond_ya(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('t')->plainTextToken;
        $checkIn = CheckIn::create([
            'user_id' => $user->id,
            'question' => 'Apakah kamu aman hari ini?',
            'status' => CheckIn::STATUS_PENDING,
            'check_in_date' => now()->toDateString(),
            'sent_at' => now(),
        ]);

        $this->postJson('/api/v1/check-ins/'.$checkIn->id.'/respond', [
            'answer' => 'YA',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'YA');
    }

    public function test_respond_tidak_notifies_emergency_contacts(): void
    {
        Queue::fake();

        $user = User::factory()->create([
            'last_known_latitude' => -6.2,
            'last_known_longitude' => 106.8,
        ]);
        EmergencyContact::create([
            'user_id' => $user->id,
            'name' => 'Ibu',
            'phone' => '085777433886',
            'notify_on_need_help' => true,
        ]);

        $token = $user->createToken('t')->plainTextToken;
        $checkIn = CheckIn::create([
            'user_id' => $user->id,
            'question' => 'Apakah kamu aman hari ini?',
            'status' => CheckIn::STATUS_PENDING,
            'check_in_date' => now()->toDateString(),
            'sent_at' => now(),
        ]);

        $this->postJson('/api/v1/check-ins/'.$checkIn->id.'/respond', [
            'answer' => 'TIDAK',
            'latitude' => -6.2,
            'longitude' => 106.8,
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'TIDAK');

        Queue::assertPushed(NotifyEmergencyContactsJob::class, function (NotifyEmergencyContactsJob $job) use ($user, $checkIn) {
            return $job->reason === 'check_in_not_safe'
                && $job->userId === $user->id
                && $job->checkInId === $checkIn->id;
        });
    }

    public function test_escalation_warning_then_emergency(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        EmergencyContact::create([
            'user_id' => $user->id,
            'name' => 'Ibu',
            'phone' => '085777433886',
            'notify_on_need_help' => true,
        ]);

        $checkIn = CheckIn::create([
            'user_id' => $user->id,
            'question' => 'Apakah kamu aman hari ini?',
            'status' => CheckIn::STATUS_PENDING,
            'check_in_date' => now()->subDays(2)->toDateString(),
            'sent_at' => now()->subHours(37),
        ]);

        $service = app(CheckInService::class);
        $first = $service->processEscalations();
        $this->assertSame(1, $first['warned']);
        $this->assertSame(0, $first['emergencies']);
        Queue::assertPushed(SendCheckInFcmJob::class);

        $checkIn->refresh();
        $checkIn->forceFill([
            'warned_at' => now()->subHours(7),
        ])->save(['timestamps' => false]);

        $second = $service->processEscalations();
        $this->assertSame(0, $second['warned']);
        $this->assertSame(1, $second['emergencies']);

        Queue::assertPushed(NotifyEmergencyContactsJob::class, function (NotifyEmergencyContactsJob $job) {
            return $job->reason === 'check_in_no_response';
        });
    }
}
