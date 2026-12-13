<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register(): void
    {
        config(['selamet.otp.required_on_register' => false]);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.phone', '081234567890')
            ->assertJsonMissingPath('data.user.email')
            ->assertJsonStructure(['data' => ['token']]);

        $this->assertDatabaseHas('users', [
            'phone' => '081234567890',
            'name' => 'Budi Santoso',
        ]);
    }

    public function test_user_can_login_and_access_me(): void
    {
        $user = User::factory()->create([
            'phone' => '081234567890',
            'password' => 'Password123!',
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'phone' => '081234567890',
            'password' => 'Password123!',
            'device_name' => 'Pixel 8',
        ]);

        $login->assertOk()
            ->assertJsonPath('success', true);

        $token = $login->json('data.token');

        $this->getJson('/api/v1/auth/me', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.phone', '081234567890')
            ->assertJsonMissingPath('data.email');
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->create([
            'password' => 'Password123!',
        ]);

        $plainTextToken = $user->createToken('mobile')->plainTextToken;

        $this->postJson('/api/v1/auth/logout', [], [
            'Authorization' => 'Bearer '.$plainTextToken,
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(0, PersonalAccessToken::count());

        // Guard dapat tertahan di memori dalam satu test case; reset agar mirip request HTTP baru.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/auth/me', [
            'Authorization' => 'Bearer '.$plainTextToken,
        ])
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_user_can_change_password(): void
    {
        $user = User::factory()->create([
            'password' => 'PasswordLama1!',
        ]);

        $currentToken = $user->createToken('mobile')->plainTextToken;
        $otherToken = $user->createToken('tablet')->plainTextToken;

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'PasswordLama1!',
            'password' => 'PasswordBaru1!',
            'password_confirmation' => 'PasswordBaru1!',
        ], [
            'Authorization' => 'Bearer '.$currentToken,
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('PasswordBaru1!', $user->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'tablet',
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'mobile',
        ]);

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/auth/login', [
            'phone' => $user->phone,
            'password' => 'PasswordBaru1!',
        ])->assertOk();

        $this->getJson('/api/v1/auth/me', [
            'Authorization' => 'Bearer '.$otherToken,
        ])->assertUnauthorized();
    }

    public function test_change_password_rejects_wrong_current_password(): void
    {
        $user = User::factory()->create([
            'password' => 'PasswordLama1!',
        ]);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'salah',
            'password' => 'PasswordBaru1!',
            'password_confirmation' => 'PasswordBaru1!',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_register_validation_errors_use_envelope(): void
    {
        $this->postJson('/api/v1/auth/register', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors']);
    }
}
