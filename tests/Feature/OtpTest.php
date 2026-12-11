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

    public function test_verify_otp_returns_verification_token(): void
    {
        OtpCode::create([
            'phone' => '085777433886',
            'purpose' => 'register',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '085777433886',
            'code' => '123456',
            'purpose' => 'register',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['verification_token']]);
    }

    public function test_register_requires_valid_otp_token_when_enabled(): void
    {
        config(['selamet.otp.required_on_register' => true]);

        OtpCode::create([
            'phone' => '081234567890',
            'purpose' => 'register',
            'code_hash' => Hash::make('654321'),
            'expires_at' => now()->addMinutes(5),
            'verified_at' => now(),
            'verification_token' => 'token-register-ok-123456789012',
            'token_expires_at' => now()->addMinutes(15),
        ]);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi',
            'phone' => '081234567890',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'verification_token' => 'token-register-ok-123456789012',
        ])
            ->assertCreated()
            ->assertJsonPath('data.user.phone', '081234567890');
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
