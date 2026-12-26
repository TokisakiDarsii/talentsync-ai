<?php

namespace Database\Factories;

use App\Enums\ParseStatus;
use App\Models\Resume;
use App\Models\ResumeExtraction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ResumeExtraction> */
class ResumeExtractionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'resume_id' => Resume::factory(),
            'status' => ParseStatus::Pending,
        ];
    }

    public function parsed(): static
    {
        return $this->state(fn () => [
            'status' => ParseStatus::Parsed,
            'raw_text' => fake()->paragraphs(4, true),
            'structured' => [
                'full_name' => fake()->name(),
                'email' => fake()->safeEmail(),
                'phone' => '+63 917 000 0000',
                'location' => 'Manila',
                'summary' => fake()->sentence(12),
                'skills' => ['JavaScript', 'React', 'SQL'],
                'education' => [['institution' => 'Sample University', 'degree' => "Bachelor's degree", 'field' => 'Computer Engineering', 'year' => '2022']],
                'experience' => [['company' => 'Sample Company', 'title' => 'Junior Developer', 'period' => '2022 - 2024', 'description' => 'Built internal web tools.']],
                'certifications' => [],
                'keywords' => ['web development'],
            ],
            'confidence' => 0.85,
            'model' => 'rules-v1',
            'parsed_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(['status' => ParseStatus::Failed, 'error' => 'We could not read text from this file.']);
    }

    public function verified(): static
    {
        return $this->state(['verified_at' => now()]);
    }
}