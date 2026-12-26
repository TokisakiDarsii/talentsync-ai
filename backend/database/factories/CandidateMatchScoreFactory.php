<?php

namespace Database\Factories;

use App\Enums\MatchLevel;
use App\Enums\TaskStatus;
use App\Models\Application;
use App\Models\CandidateMatchScore;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CandidateMatchScore> */
class CandidateMatchScoreFactory extends Factory
{
    public function definition(): array
    {
        return [
            'application_id' => Application::factory(),
            'status' => TaskStatus::Pending,
        ];
    }

    public function completed(int $overall = 82): static
    {
        return $this->state(fn () => [
            'status' => TaskStatus::Completed,
            'overall' => $overall,
            'level' => MatchLevel::fromScore($overall),
            'criteria' => [
                ['key' => 'required_skills', 'label' => 'Required skills', 'weight' => 45, 'score' => $overall, 'detail' => '2 of 3 required skills found in the resume.'],
                ['key' => 'preferred_skills', 'label' => 'Preferred skills', 'weight' => 15, 'score' => null, 'detail' => 'This job lists no preferred skills.'],
                ['key' => 'experience', 'label' => 'Relevant experience', 'weight' => 25, 'score' => $overall, 'detail' => 'Experience meets the minimum.'],
                ['key' => 'education', 'label' => 'Education', 'weight' => 15, 'score' => 100, 'detail' => 'Meets the education requirement.'],
            ],
            'matching_skills' => ['PHP', 'Laravel'],
            'missing_skills' => ['MySQL'],
            'preferred_matching' => [],
            'preferred_missing' => [],
            'analysis' => ['summary' => 'The resume lists 4 skills.', 'strengths' => [], 'review_points' => []],
            'explanation' => 'Matched 2 of 3 required skills.',
            'weights' => ['required_skills' => 45, 'preferred_skills' => 15, 'experience' => 25, 'education' => 15],
            'model' => 'rules-v1',
            'generated_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(['status' => TaskStatus::Failed, 'error' => 'The analysis could not be completed.']);
    }
}