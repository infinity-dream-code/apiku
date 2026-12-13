<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '08'.fake()->unique()->numerify('##########'),
            'password' => 'password',
            'phone_verified_at' => now(),
            'is_active' => true,
            'check_in_enabled' => true,
            'remember_token' => Str::random(10),
        ];
    }
}
