<?php

namespace Database\Factories;

use App\Models\InterviewAnswer;
use App\Models\InterviewQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InterviewAnswer> */
class InterviewAnswerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'interview_question_id' => InterviewQuestion::factory(),
            'answer' => fake()->paragraph(),
            'answered_at' => now(),
        ];
    }
}