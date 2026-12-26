<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\RecruiterNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecruiterNote> */
class RecruiterNoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'application_id' => Application::factory(),
            'author_id' => User::factory()->recruiter(),
            'body' => fake()->sentence(10),
        ];
    }
}