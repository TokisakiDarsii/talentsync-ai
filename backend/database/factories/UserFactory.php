<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Applicant,
            'is_active' => true,
            'phone' => fake()->optional(0.6)->numerify('+63 9## ### ####'),
            'location' => fake()->randomElement(['Manila', 'Quezon City', 'Cebu', 'Davao', 'Pampanga', 'Makati']),
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(['role' => UserRole::Admin]);
    }

    public function recruiter(): static
    {
        return $this->state(['role' => UserRole::Recruiter]);
    }

    public function applicant(): static
    {
        return $this->state(['role' => UserRole::Applicant]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }
}