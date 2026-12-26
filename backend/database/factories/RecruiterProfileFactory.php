<?php

namespace Database\Factories;

use App\Models\RecruiterProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecruiterProfile> */
class RecruiterProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->recruiter(),
            'company' => fake()->company(),
            'job_title' => 'HR Recruiter',
        ];
    }
}