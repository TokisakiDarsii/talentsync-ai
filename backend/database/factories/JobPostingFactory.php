<?php

namespace Database\Factories;

use App\Enums\EducationLevel;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\SkillType;
use App\Models\JobCategory;
use App\Models\JobPosting;
use App\Models\JobSkill;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobPosting> */
class JobPostingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'recruiter_id' => User::factory()->recruiter(),
            'category_id' => JobCategory::factory(),
            'title' => fake()->jobTitle(),
            'description' => fake()->paragraphs(3, true),
            'education_level' => fake()->randomElement(EducationLevel::cases()),
            'min_experience_years' => fake()->numberBetween(0, 5),
            'employment_type' => fake()->randomElement(EmploymentType::cases()),
            'location' => fake()->randomElement(['Manila', 'Quezon City', 'Cebu', 'Davao', 'Pampanga', 'Remote']),
            'deadline' => now()->addDays(30)->toDateString(),
            'positions' => fake()->numberBetween(1, 3),
            'status' => JobStatus::Published,
            'published_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => JobStatus::Draft, 'published_at' => null]);
    }

    public function closed(): static
    {
        return $this->state(['deadline' => now()->subDays(3)->toDateString()]);
    }

    /**
     * @param  list<string>  $required
     * @param  list<string>  $preferred
     */
    public function withSkills(array $required = ['PHP', 'Laravel', 'MySQL'], array $preferred = ['Redis']): static
    {
        return $this->afterCreating(function (JobPosting $job) use ($required, $preferred) {
            foreach ($required as $name) {
                JobSkill::factory()->create(['job_posting_id' => $job->id, 'name' => $name, 'type' => SkillType::Required]);
            }
            foreach ($preferred as $name) {
                JobSkill::factory()->create(['job_posting_id' => $job->id, 'name' => $name, 'type' => SkillType::Preferred]);
            }
        });
    }
}