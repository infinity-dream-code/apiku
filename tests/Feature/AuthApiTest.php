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
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '081234567890',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'budi@example.com')
            ->assertJsonStructure(['data' => ['token']]);

        $this->assertDatabaseHas('users', [
            'email' => 'budi@example.com',
            'phone' => '081234567890',
        ]);
    }

    public function test_user_can_login_and_access_me(): void
    {
        $user = User::factory()->create([
            'email' => 'budi@example.com',
            'password' => 'Password123!',
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'budi@example.com',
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
            ->assertJsonPath('data.email', 'budi@example.com');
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
