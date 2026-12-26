<?php

namespace Tests\Feature\Reports;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    public function test_guests_cannot_access_reports(): void
    {
        $this->getJson('/api/reports/applications-per-job')
            ->assertUnauthorized();

        $this->getJson('/api/reports/applications-per-job/export')
            ->assertUnauthorized();
    }

    public function test_applicants_cannot_access_reports(): void
    {
        $applicant = User::factory()->applicant()->create();

        $this->actingAs($applicant, 'sanctum')
            ->getJson('/api/reports/applications-per-job')
            ->assertForbidden();
    }

    public function test_admin_can_access_all_report_types(): void
    {
        $admin = User::factory()->admin()->create();

        $types = [
            'applications-per-job',
            'status-distribution',
            'monthly-activity',
            'conversion',
            'interviews',
            'hiring',
        ];

        foreach ($types as $type) {
            $this->actingAs($admin, 'sanctum')
                ->getJson("/api/reports/{$type}")
                ->assertOk()
                ->assertJsonStructure([
                    'data' => ['columns', 'rows'],
                ]);
        }
    }

    public function test_recruiter_only_sees_own_jobs(): void
    {
        $recruiter = $this->recruiter();
        $otherRecruiter = $this->recruiter();

        $ownJob = $this->openJob($recruiter, [
            'title' => 'Recruiter Own Job',
        ]);

        $otherJob = $this->openJob($otherRecruiter, [
            'title' => 'Other Recruiter Job',
        ]);

        $this->applicationFor($ownJob);
        $this->applicationFor($otherJob);

        $response = $this->actingAs($recruiter, 'sanctum')
            ->getJson('/api/reports/applications-per-job')
            ->assertOk();

        $jobs = collect($response->json('data.rows'))->pluck('job');

        $this->assertContains('Recruiter Own Job', $jobs);
        $this->assertNotContains('Other Recruiter Job', $jobs);
    }

    public function test_invalid_report_type_returns_not_found(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/invalid-report')
            ->assertNotFound();
    }

    public function test_monthly_activity_validates_months(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/monthly-activity?months=6')
            ->assertOk();

        $this->getJson('/api/reports/monthly-activity?months=5')
            ->assertUnprocessable();
    }

    public function test_admin_can_export_report_as_csv(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin, 'sanctum')
            ->get('/api/reports/applications-per-job/export');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $response->assertHeader('content-disposition');
    }
}
