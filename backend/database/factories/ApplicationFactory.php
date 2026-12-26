<?php

namespace Database\Factories;

use App\Enums\ApplicationStatus;
use App\Models\ApplicantProfile;
use App\Models\Application;
use App\Models\ApplicationStatusHistory;
use App\Models\JobPosting;
use App\Models\Resume;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Application> */
class ApplicationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'job_posting_id' => JobPosting::factory(),
            'applicant_profile_id' => ApplicantProfile::factory(),
            // Defined after applicant_profile_id on purpose: the resume belongs to the same applicant.
            'resume_id' => fn (array $attributes) => Resume::factory()->create(['applicant_profile_id' => $attributes['applicant_profile_id']])->id,
            'cover_letter' => fake()->optional(0.6)->paragraph(),
            'status' => ApplicationStatus::Submitted,
            'created_at' => now()->subDays(9),
        ];
    }

    // Every application gets a status history that matches its status, one row per step, one day apart.
    public function configure(): static
    {
        return $this->afterCreating(function (Application $application) {
            $path = ApplicationStatus::typicalPath($application->status);
            $start = $application->created_at->copy();
            $applicantUserId = $application->applicantProfile->user_id;
            $recruiterId = $application->jobPosting->recruiter_id;

            foreach ($path as $i => $status) {
                ApplicationStatusHistory::factory()->create([
                    'application_id' => $application->id,
                    'from_status' => $i === 0 ? null : $path[$i - 1],
                    'to_status' => $status,
                    'changed_by' => ($i === 0 || $status === ApplicationStatus::Withdrawn) ? $applicantUserId : $recruiterId,
                    'created_at' => $start->copy()->addDays($i),
                ]);
            }

            $application->forceFill(['status_changed_at' => $start->copy()->addDays(count($path) - 1)])->saveQuietly();
        });
    }
}