<?php

namespace Tests\Feature\Database;

use App\Enums\UserRole;
use App\Models\Application;
use App\Models\JobCategory;
use App\Models\JobPosting;
use App\Models\Resume;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_create_the_sample_accounts_and_data(): void
    {
        $this->seed();

        $this->assertSame(UserRole::Admin, User::query()->where('email', 'admin@example.com')->first()->role);
        $this->assertSame(UserRole::Recruiter, User::query()->where('email', 'recruiter@example.com')->first()->role);
        $this->assertSame(UserRole::Applicant, User::query()->where('email', 'applicant@example.com')->first()->role);

        $this->assertSame(5, JobCategory::query()->count());
        $this->assertSame(12, JobPosting::query()->count());
        $this->assertSame(10, Application::query()->count());
        $this->assertSame(100, array_sum(SystemSetting::get('matching.weights')));
    }

    public function test_every_seeded_application_has_a_history_that_ends_in_its_status(): void
    {
        $this->seed();

        foreach (Application::query()->with('statusHistories')->get() as $application) {
            $last = $application->statusHistories->sortBy('id')->last();
            $this->assertSame($application->status, $last->to_status, "Application {$application->id}");
            $this->assertNull($application->statusHistories->sortBy('id')->first()->from_status);
        }
    }

    public function test_the_sample_applicant_has_a_resume_but_no_applications(): void
    {
        $this->seed();

        $alex = User::query()->where('email', 'applicant@example.com')->first();
        $this->assertSame(1, Resume::query()->whereHas('applicantProfile', fn ($q) => $q->where('user_id', $alex->id))->count());
        $this->assertSame(0, Application::query()->whereHas('applicantProfile', fn ($q) => $q->where('user_id', $alex->id))->count());
    }

    public function test_seeding_twice_does_not_duplicate_anything(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(3, User::query()->whereIn('email', ['admin@example.com', 'recruiter@example.com', 'applicant@example.com'])->count());
        $this->assertSame(12, JobPosting::query()->count());
        $this->assertSame(5, JobCategory::query()->count());
    }

    public function test_no_default_accounts_are_created_in_production(): void
    {
        $this->app['env'] = 'production';

        // Run the class directly: the db:seed command asks for confirmation in production.
        app(UserSeeder::class)->run();

        $this->assertSame(0, User::query()->count());
    }
}