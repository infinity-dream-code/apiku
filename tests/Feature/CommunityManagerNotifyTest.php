<?php

namespace Tests\Feature;

use App\Jobs\NotifyEmergencyContactsJob;
use App\Jobs\SendFonnteMessageJob;
use App\Models\Community;
use App\Models\CommunityMembership;
use App\Models\EarthquakeEvent;
use App\Models\EmergencyContact;
use App\Models\EmergencyNotificationLog;
use App\Models\SafetyConfirmation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CommunityManagerNotifyTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifies_rt_and_emergency_contact_when_different_numbers(): void
    {
        Queue::fake([SendFonnteMessageJob::class]);

        $rt = User::factory()->create(['phone' => '081200000001', 'name' => 'Pak RT']);
        $warga = User::factory()->create(['phone' => '081200000002', 'name' => 'Warga']);
        $keluarga = '081200000099';

        $community = Community::create([
            'code' => 'INA-2026-TEST-DESA-RT01',
            'name' => 'RT 01 Test',
            'type' => 'rt',
            'district' => 'Test',
            'village' => 'Desa',
            'rt' => '01',
            'owner_user_id' => $rt->id,
            'is_active' => true,
        ]);

        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $rt->id,
            'role' => CommunityMembership::ROLE_OWNER,
            'status' => CommunityMembership::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);
        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $warga->id,
            'role' => CommunityMembership::ROLE_MEMBER,
            'status' => CommunityMembership::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        EmergencyContact::create([
            'user_id' => $warga->id,
            'name' => 'Keluarga',
            'phone' => $keluarga,
            'notify_on_need_help' => true,
            'notify_on_sos' => true,
        ]);

        $event = EarthquakeEvent::factory()->create();
        $safety = SafetyConfirmation::create([
            'user_id' => $warga->id,
            'earthquake_event_id' => $event->id,
            'status' => SafetyConfirmation::STATUS_NEED_HELP,
            'responded_at' => now(),
        ]);

        (new NotifyEmergencyContactsJob(
            userId: $warga->id,
            reason: 'need_help',
            safetyConfirmationId: $safety->id,
        ))->handle();

        $logs = EmergencyNotificationLog::query()->where('user_id', $warga->id)->get();
        $phones = $logs->pluck('target_phone')->map(fn ($p) => \App\Support\PhoneNumber::canonical($p))->all();

        $this->assertCount(2, $logs);
        $this->assertContains('081200000001', $phones);
        $this->assertContains('081200000099', $phones);
        Queue::assertPushed(SendFonnteMessageJob::class, 2);
    }

    public function test_dedupes_when_emergency_contact_is_rt(): void
    {
        Queue::fake([SendFonnteMessageJob::class]);

        $rt = User::factory()->create(['phone' => '081200000010', 'name' => 'Pak RT']);
        $warga = User::factory()->create(['phone' => '081200000011', 'name' => 'Warga']);

        $community = Community::create([
            'code' => 'INA-2026-TEST-DESA-RT02',
            'name' => 'RT 02 Test',
            'type' => 'rt',
            'district' => 'Test',
            'village' => 'Desa',
            'rt' => '02',
            'owner_user_id' => $rt->id,
            'is_active' => true,
        ]);

        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $rt->id,
            'role' => CommunityMembership::ROLE_OWNER,
            'status' => CommunityMembership::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);
        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $warga->id,
            'role' => CommunityMembership::ROLE_MEMBER,
            'status' => CommunityMembership::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        // Kontak darurat = nomor RT (format 62 vs 08 harus tetap dedupe)
        EmergencyContact::create([
            'user_id' => $warga->id,
            'name' => 'Pak RT',
            'phone' => '6281200000010',
            'notify_on_need_help' => true,
            'notify_on_sos' => true,
        ]);

        $event = EarthquakeEvent::factory()->create();
        $safety = SafetyConfirmation::create([
            'user_id' => $warga->id,
            'earthquake_event_id' => $event->id,
            'status' => SafetyConfirmation::STATUS_NEED_HELP,
            'responded_at' => now(),
        ]);

        (new NotifyEmergencyContactsJob(
            userId: $warga->id,
            reason: 'need_help',
            safetyConfirmationId: $safety->id,
        ))->handle();

        $logs = EmergencyNotificationLog::query()->where('user_id', $warga->id)->get();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString('pengelola komunitas', $logs->first()->message);
        $this->assertStringContainsString('hanya dikirim sekali', $logs->first()->message);
        Queue::assertPushed(SendFonnteMessageJob::class, 1);
    }
}
