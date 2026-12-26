<?php

namespace Database\Factories;

use App\Enums\EvaluationStatus;
use App\Enums\InterviewSessionStatus;
use App\Models\Application;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InterviewSession> */
class InterviewSessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'application_id' => Application::factory(),
            'created_by' => User::factory()->recruiter(),
            'status' => InterviewSessionStatus::Ready,
            'evaluation_status' => EvaluationStatus::None,
            'technical_count' => 3,
            'behavioral_count' => 2,
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn () => [
            'status' => InterviewSessionStatus::Submitted,
            'evaluation_status' => EvaluationStatus::Pending,
            'started_at' => now()->subHour(),
            'submitted_at' => now(),
        ]);
    }
}