<?php

namespace Database\Factories;

use App\Enums\QuestionKind;
use App\Models\InterviewQuestion;
use App\Models\InterviewSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InterviewQuestion> */
class InterviewQuestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'interview_session_id' => InterviewSession::factory(),
            'position' => 1,
            'kind' => QuestionKind::Technical,
            'competency' => 'PHP',
            'text' => 'Explain how you have used PHP in a project, and describe one challenge you faced.',
            'parent_question_id' => null,
        ];
    }
}