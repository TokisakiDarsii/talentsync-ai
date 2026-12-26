<?php

namespace Database\Factories;

use App\Enums\SkillSource;
use App\Models\ApplicantProfile;
use App\Models\ApplicantSkill;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ApplicantSkill> */
class ApplicantSkillFactory extends Factory
{
    public function definition(): array
    {
        return [
            'applicant_profile_id' => ApplicantProfile::factory(),
            'name' => fake()->unique()->word(),
            'source' => SkillSource::Manual,
        ];
    }
}