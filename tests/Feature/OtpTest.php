<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_then_otp_then_access_token(): void
    {
        config([
            'selamet.otp.required_on_register' => true,
            'fonnte.token' => 'test-fonnte-token',
        ]);

        Http::fake([
            'https://api.fonnte.com/*' => Http::response(['status' => true, 'detail' => 'success'], 200),
        ]);

        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi',
            'phone' => '081234567890',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $register->assertCreated()
            ->assertJsonPath('data.otp_required', true)
            ->assertJsonPath('data.otp_sent', true)
            ->assertJsonPath('data.token', null);

        $this->assertDatabaseHas('users', [
            'phone' => '081234567890',
            'phone_verified_at' => null,
        ]);

        // Simulasikan kode yang sama dengan yang disimpan (replace hash untuk tes).
        OtpCode::query()->where('phone', '081234567890')->delete();
        OtpCode::create([
            'phone' => '081234567890',
            'purpose' => 'register',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(5),
        ]);

        $verify = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '081234567890',
            'code' => '123456',
            'purpose' => 'register',
        ]);

        $verify->assertOk()
            ->assertJsonStructure(['data' => ['access_token', 'user']]);

        $this->assertNotNull($verify->json('data.access_token'));
        $this->assertDatabaseHas('users', [
            'phone' => '081234567890',
        ]);
        $this->assertNotNull(User::where('phone', '081234567890')->value('phone_verified_at'));
    }

    public function test_send_otp_via_fonnte(): void
    {
        config(['fonnte.token' => 'test-fonnte-token']);

        Http::fake([
            'https://api.fonnte.com/*' => Http::response(['status' => true, 'detail' => 'success'], 200),
        ]);

        $this->postJson('/api/v1/auth/otp/send', [
            'phone' => '085777433886',
            'purpose' => 'register',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.phone', '085777433886');

        $this->assertDatabaseHas('otp_codes', [
            'phone' => '085777433886',
            'purpose' => 'register',
        ]);
    }

    public function test_emergency_contact_requires_otp_when_enabled(): void
    {
        config(['selamet.otp.required_on_emergency_contact' => true]);

        $user = User::factory()->create();
        $token = $user->createToken('t')->plainTextToken;

        OtpCode::create([
            'phone' => '085777433886',
            'purpose' => 'emergency_contact',
            'code_hash' => Hash::make('111222'),
            'expires_at' => now()->addMinutes(5),
            'verified_at' => now(),
            'verification_token' => 'token-contact-ok-1234567890123',
            'token_expires_at' => now()->addMinutes(15),
        ]);

        $this->postJson('/api/v1/emergency-contacts', [
            'name' => 'Ibu',
            'phone' => '085777433886',
            'verification_token' => 'token-contact-ok-1234567890123',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertCreated()
            ->assertJsonPath('data.phone', '085777433886');
    }
}
