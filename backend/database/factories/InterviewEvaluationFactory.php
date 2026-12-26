<?php

namespace Database\Factories;

use App\Models\InterviewEvaluation;
use App\Models\InterviewSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InterviewEvaluation> */
class InterviewEvaluationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'interview_session_id' => InterviewSession::factory(),
            'model' => 'rules-v1',
            'overall' => 3.4,
            'criteria' => [['key' => 'relevance', 'label' => 'Relevance', 'score' => 4]],
            'answers' => [],
            'strengths' => [],
            'concerns' => [],
            'suggestions' => [],
            'disclaimer' => 'Generated from the written answers only. It can be wrong. Review the answers yourself.',
            'generated_at' => now(),
        ];
    }
}