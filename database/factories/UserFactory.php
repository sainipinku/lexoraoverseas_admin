<?php

namespace Database\Factories;

use App\Enums\Platform;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'login_id' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('98########'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Admin,
            'platform' => Platform::Web,
            'department_id' => null,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function superAdmin(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::SuperAdmin,
            'platform' => Platform::Web,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::Admin,
            'platform' => Platform::Web,
        ]);
    }

    public function bottomTl(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::BottomTl,
            'platform' => Platform::Mobile,
        ]);
    }

    public function topTl(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::TopTl,
            'platform' => Platform::Mobile,
        ]);
    }

    public function midTl(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::MidTl,
            'platform' => Platform::Mobile,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
