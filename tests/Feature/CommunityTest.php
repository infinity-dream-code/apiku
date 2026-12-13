<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityJoinRequest;
use App\Models\CommunityMembership;
use App\Models\CommunityRosterEntry;
use App\Models\EarthquakeEvent;
use App\Models\SafetyConfirmation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CommunityTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_community_and_import_roster(): void
    {
        $owner = User::factory()->create();
        $token = $owner->createToken('t')->plainTextToken;

        $create = $this->postJson('/api/v1/communities', [
            'name' => 'RT 05 Melati',
            'type' => 'rt',
            'district' => 'Sukajadi',
            'village' => 'Pasteur',
            'rt' => '05',
            'rw' => '02',
            'roster' => [
                ['nik' => '3201010101010001', 'name' => 'Budi'],
                ['nik' => '3201010101010002', 'name' => 'Siti'],
            ],
        ], [
            'Authorization' => 'Bearer '.$token,
        ])->assertCreated();

        $code = $create->json('data.community.code');
        $id = $create->json('data.community.id');

        $this->assertStringStartsWith('INA-', $code);
        $this->assertDatabaseHas('community_memberships', [
            'community_id' => $id,
            'user_id' => $owner->id,
            'role' => CommunityMembership::ROLE_OWNER,
        ]);
        $this->assertDatabaseCount('community_roster_entries', 2);

        $csv = "Nomor Induk Kependudukan\n3201010101010003\n3201010101010004\n";
        $file = UploadedFile::fake()->createWithContent('roster.csv', $csv);

        $this->post('/api/v1/communities/'.$id.'/roster', [
            'file' => $file,
        ], [
            'Authorization' => 'Bearer '.$token,
        ])->assertOk()
            ->assertJsonPath('data.added', 2)
            ->assertJsonPath('data.parsed', 2);
    }

    public function test_listed_nik_can_register_directly(): void
    {
        $owner = User::factory()->create();
        $community = Community::create([
            'code' => 'INA-2026-TEST-DESA-RT05',
            'name' => 'RT Test',
            'type' => 'rt',
            'district' => 'Test',
            'village' => 'Desa',
            'rt' => '05',
            'owner_user_id' => $owner->id,
            'is_active' => true,
        ]);
        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $owner->id,
            'role' => CommunityMembership::ROLE_OWNER,
            'status' => CommunityMembership::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);
        CommunityRosterEntry::create([
            'community_id' => $community->id,
            'nik' => '3201010101010001',
            'name' => 'Budi',
            'status' => CommunityRosterEntry::STATUS_LISTED,
        ]);

        config(['selamet.otp.required_on_register' => false]);

        $this->postJson('/api/v1/communities/preview-join', [
            'code' => $community->code,
            'nik' => '3201010101010001',
        ])->assertOk()
            ->assertJsonPath('data.nik_listed', true);

        $this->postJson('/api/v1/communities/register', [
            'code' => $community->code,
            'nik' => '3201010101010001',
            'name' => 'Budi Santoso',
            'phone' => '081234567891',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'registered')
            ->assertJsonPath('data.token', fn ($t) => is_string($t) && $t !== '');

        $this->assertDatabaseHas('users', [
            'nik' => '3201010101010001',
            'phone' => '081234567891',
        ]);
        $this->assertDatabaseHas('community_memberships', [
            'community_id' => $community->id,
            'status' => CommunityMembership::STATUS_ACTIVE,
            'role' => CommunityMembership::ROLE_MEMBER,
        ]);
    }

    public function test_unlisted_nik_goes_to_pending_then_approve(): void
    {
        $owner = User::factory()->create();
        $token = $owner->createToken('t')->plainTextToken;

        $community = Community::create([
            'code' => 'INA-2026-TEST-DESA-RT07',
            'name' => 'RT Test 7',
            'type' => 'rt',
            'district' => 'Test',
            'village' => 'Desa',
            'rt' => '07',
            'owner_user_id' => $owner->id,
            'is_active' => true,
        ]);
        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $owner->id,
            'role' => CommunityMembership::ROLE_OWNER,
            'status' => CommunityMembership::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        config(['selamet.otp.required_on_register' => false]);

        $this->postJson('/api/v1/communities/register', [
            'code' => $community->code,
            'nik' => '3201010101010099',
            'name' => 'Warga Baru',
            'phone' => '081299999999',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertStatus(202)
            ->assertJsonPath('data.status', 'pending_approval');

        $this->assertDatabaseMissing('users', ['phone' => '081299999999']);
        $joinId = CommunityJoinRequest::query()->first()->id;

        $this->postJson('/api/v1/communities/'.$community->id.'/join-requests/'.$joinId.'/approve', [], [
            'Authorization' => 'Bearer '.$token,
        ])->assertOk();

        $user = User::query()->where('phone', '081299999999')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('password123', $user->password));

        $this->postJson('/api/v1/auth/login', [
            'phone' => '081299999999',
            'password' => 'password123',
        ])->assertOk();
    }

    public function test_safety_board_lists_need_help_first(): void
    {
        $owner = User::factory()->create();
        $memberSafe = User::factory()->create(['name' => 'Aman']);
        $memberHelp = User::factory()->create(['name' => 'Butuh']);

        $community = Community::create([
            'code' => 'INA-2026-BOARD-DESA-RT01',
            'name' => 'Board',
            'type' => 'rt',
            'district' => 'X',
            'village' => 'Y',
            'rt' => '01',
            'owner_user_id' => $owner->id,
            'is_active' => true,
        ]);

        foreach ([
            [$owner, CommunityMembership::ROLE_OWNER],
            [$memberSafe, CommunityMembership::ROLE_MEMBER],
            [$memberHelp, CommunityMembership::ROLE_MEMBER],
        ] as [$user, $role]) {
            CommunityMembership::create([
                'community_id' => $community->id,
                'user_id' => $user->id,
                'role' => $role,
                'status' => CommunityMembership::STATUS_ACTIVE,
                'joined_at' => now(),
            ]);
        }

        $event = EarthquakeEvent::factory()->create();

        SafetyConfirmation::create([
            'user_id' => $memberSafe->id,
            'earthquake_event_id' => $event->id,
            'status' => SafetyConfirmation::STATUS_SAFE,
            'responded_at' => now(),
        ]);
        SafetyConfirmation::create([
            'user_id' => $memberHelp->id,
            'earthquake_event_id' => $event->id,
            'status' => SafetyConfirmation::STATUS_NEED_HELP,
            'responded_at' => now(),
        ]);

        $token = $owner->createToken('t')->plainTextToken;

        $response = $this->getJson(
            '/api/v1/communities/'.$community->id.'/safety-board?earthquake_event_id='.$event->id,
            ['Authorization' => 'Bearer '.$token]
        )->assertOk();

        $this->assertSame(1, $response->json('data.summary.butuh_bantuan'));
        $this->assertSame(1, $response->json('data.summary.aman'));
        $this->assertSame('BUTUH_BANTUAN', $response->json('data.members.0.safety_status'));
    }
}
