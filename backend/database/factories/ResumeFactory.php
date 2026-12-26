<?php

namespace Database\Factories;

use App\Models\ApplicantProfile;
use App\Models\Resume;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Resume> */
class ResumeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'applicant_profile_id' => ApplicantProfile::factory(),
            'original_name' => fake()->lastName().'-cv.pdf',
            'stored_path' => 'resumes/'.fake()->uuid().'.pdf',
            'mime' => 'application/pdf',
            'size' => fake()->numberBetween(20_000, 900_000),
            'sha256' => hash('sha256', fake()->uuid()),
        ];
    }
}