<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicantProfile;
use App\Models\InterviewSchedule;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_global_dashboard_and_charts(): void
    {
        $admin = User::factory()->admin()->create();
        $recruiter = User::factory()->recruiter()->create();
        $applicant = User::factory()->applicant()->create();

        $job = JobPosting::factory()->create([
            'recruiter_id' => $recruiter->id,
        ]);

        $profile = ApplicantProfile::factory()->create([
            'user_id' => $applicant->id,
        ]);

        Application::factory()->create([
            'job_posting_id' => $job->id,
            'applicant_profile_id' => $profile->id,
            'status' => ApplicationStatus::Submitted,
        ]);

        $this->asSpa()
            ->actingAs($admin, 'web')
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.stats.total_users', 3)
            ->assertJsonPath('data.stats.recruiters', 1)
            ->assertJsonPath('data.stats.applicants', 1)
            ->assertJsonPath('data.stats.job_postings', 1)
            ->assertJsonPath('data.stats.active_vacancies', 1)
            ->assertJsonPath('data.stats.applications', 1)
            ->assertJsonPath('data.stats.hired', 0)
            ->assertJsonCount(1, 'data.charts.status_distribution')
            ->assertJsonCount(6, 'data.charts.monthly')
            ->assertJsonCount(0, 'data.upcoming_interviews');
    }

    public function test_recruiter_dashboard_only_includes_their_own_jobs_and_applications(): void
    {
        $recruiter = User::factory()->recruiter()->create();
        $otherRecruiter = User::factory()->recruiter()->create();

        $applicant = User::factory()->applicant()->create();
        $otherApplicant = User::factory()->applicant()->create();

        $job = JobPosting::factory()->create([
            'recruiter_id' => $recruiter->id,
        ]);

        $otherJob = JobPosting::factory()->create([
            'recruiter_id' => $otherRecruiter->id,
        ]);

        $profile = ApplicantProfile::factory()->create([
            'user_id' => $applicant->id,
        ]);

        $otherProfile = ApplicantProfile::factory()->create([
            'user_id' => $otherApplicant->id,
        ]);

        $application = Application::factory()->create([
            'job_posting_id' => $job->id,
            'applicant_profile_id' => $profile->id,
            'status' => ApplicationStatus::UnderReview,
        ]);

        Application::factory()->create([
            'job_posting_id' => $otherJob->id,
            'applicant_profile_id' => $otherProfile->id,
            'status' => ApplicationStatus::Submitted,
        ]);

        InterviewSchedule::factory()->create([
            'application_id' => $application->id,
            'recruiter_id' => $recruiter->id,
        ]);

        $this->asSpa()
            ->actingAs($recruiter, 'web')
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'recruiter')
            ->assertJsonPath('data.stats.active_jobs', 1)
            ->assertJsonPath('data.stats.applications', 1)
            ->assertJsonPath('data.stats.under_review', 1)
            ->assertJsonPath('data.stats.shortlisted', 0)
            ->assertJsonPath('data.stats.upcoming_interviews', 1)
            ->assertJsonCount(1, 'data.upcoming_interviews')
            ->assertJsonPath('data.upcoming_interviews.0.applicant.name', $applicant->name)
            ->assertJsonCount(1, 'data.charts.status_distribution')
            ->assertJsonCount(6, 'data.charts.monthly');
    }

    public function test_applicant_dashboard_only_includes_their_own_applications(): void
    {
        $applicant = User::factory()->applicant()->create();
        $otherApplicant = User::factory()->applicant()->create();
        $recruiter = User::factory()->recruiter()->create();

        $job = JobPosting::factory()->create([
            'recruiter_id' => $recruiter->id,
        ]);

        $profile = ApplicantProfile::factory()->create([
            'user_id' => $applicant->id,
        ]);

        $otherProfile = ApplicantProfile::factory()->create([
            'user_id' => $otherApplicant->id,
        ]);

        $application = Application::factory()->create([
            'job_posting_id' => $job->id,
            'applicant_profile_id' => $profile->id,
            'status' => ApplicationStatus::Offered,
        ]);

        Application::factory()->create([
            'job_posting_id' => $job->id,
            'applicant_profile_id' => $otherProfile->id,
            'status' => ApplicationStatus::Hired,
        ]);

        InterviewSchedule::factory()->create([
            'application_id' => $application->id,
            'recruiter_id' => $recruiter->id,
        ]);

        $this->asSpa()
            ->actingAs($applicant, 'web')
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.role', 'applicant')
            ->assertJsonPath('data.stats.applications', 1)
            ->assertJsonPath('data.stats.active_applications', 1)
            ->assertJsonPath('data.stats.upcoming_interviews', 1)
            ->assertJsonPath('data.stats.offers', 1)
            ->assertJsonMissingPath('data.charts')
            ->assertJsonCount(1, 'data.upcoming_interviews')
            ->assertJsonMissingPath('data.upcoming_interviews.0.applicant');
    }

    public function test_guest_cannot_view_dashboard(): void
    {
        $this->asSpa()
            ->getJson('/api/dashboard')
            ->assertUnauthorized();
    }
}
