<?php

namespace Database\Factories;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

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
            'email' => strtolower(fake()->unique()->safeEmail()),
            'password' => static::$password ??= Hash::make('password123'),
            'status' => UserStatus::Active,
            'phone' => '017'.fake()->numerify('########'),
            'business_name' => fake()->company(),
            'location' => fake()->randomElement(['Gazipur', 'Narayanganj', 'Dhaka', 'Savar']),
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => UserStatus::Suspended]);
    }
}
