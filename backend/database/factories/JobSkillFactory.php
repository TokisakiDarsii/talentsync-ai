<?php

namespace Database\Factories;

use App\Enums\SkillType;
use App\Models\JobPosting;
use App\Models\JobSkill;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobSkill> */
class JobSkillFactory extends Factory
{
    public function definition(): array
    {
        return [
            'job_posting_id' => JobPosting::factory(),
            'name' => fake()->unique()->word(),
            'type' => SkillType::Required,
        ];
    }
}