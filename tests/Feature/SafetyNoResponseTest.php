<?php

namespace Tests\Feature;

use App\Jobs\NotifyEmergencyContactsJob;
use App\Jobs\ProcessUnansweredSafetyConfirmationsJob;
use App\Models\EarthquakeEvent;
use App\Models\EmergencyContact;
use App\Models\SafetyConfirmation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SafetyNoResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_unanswered_safety_after_timeout_dispatches_emergency_notify(): void
    {
        Queue::fake();

        $user = User::factory()->create([
            'last_known_latitude' => -8.58,
            'last_known_longitude' => 116.10,
        ]);

        EmergencyContact::create([
            'user_id' => $user->id,
            'name' => 'Ibu',
            'phone' => '085777433886',
            'notify_on_need_help' => true,
        ]);

        $event = EarthquakeEvent::factory()->create();

        $confirmation = SafetyConfirmation::create([
            'user_id' => $user->id,
            'earthquake_event_id' => $event->id,
            'status' => SafetyConfirmation::STATUS_PENDING,
        ]);
        $confirmation->forceFill([
            'created_at' => now()->subHours(7),
            'updated_at' => now()->subHours(7),
        ])->save(['timestamps' => false]);

        (new ProcessUnansweredSafetyConfirmationsJob)->handle();

        $confirmation->refresh();
        $this->assertNotNull($confirmation->no_response_notified_at);
        $this->assertSame(SafetyConfirmation::STATUS_PENDING, $confirmation->status);

        Queue::assertPushed(NotifyEmergencyContactsJob::class, function (NotifyEmergencyContactsJob $job) use ($user, $confirmation) {
            return $job->userId === $user->id
                && $job->reason === 'no_response'
                && $job->safetyConfirmationId === $confirmation->id;
        });
    }

    public function test_recent_pending_is_not_escalated_yet(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $event = EarthquakeEvent::factory()->create();

        SafetyConfirmation::create([
            'user_id' => $user->id,
            'earthquake_event_id' => $event->id,
            'status' => SafetyConfirmation::STATUS_PENDING,
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        (new ProcessUnansweredSafetyConfirmationsJob)->handle();

        Queue::assertNotPushed(NotifyEmergencyContactsJob::class);
    }

    public function test_already_responded_is_not_escalated(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $event = EarthquakeEvent::factory()->create();

        SafetyConfirmation::create([
            'user_id' => $user->id,
            'earthquake_event_id' => $event->id,
            'status' => SafetyConfirmation::STATUS_SAFE,
            'responded_at' => now()->subHours(5),
            'created_at' => now()->subHours(7),
            'updated_at' => now()->subHours(5),
        ]);

        (new ProcessUnansweredSafetyConfirmationsJob)->handle();

        Queue::assertNotPushed(NotifyEmergencyContactsJob::class);
    }
}
