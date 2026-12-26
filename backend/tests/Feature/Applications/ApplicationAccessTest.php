<?php

namespace Tests\Feature\Applications;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class ApplicationAccessTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    public function test_guests_and_admins_cannot_use_applications(): void
    {
        $application = $this->applicationFor($this->openJob());

        $this->getJson('/api/applications')->assertUnauthorized();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin, 'sanctum')->getJson('/api/applications')->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson('/api/applications/'.$application->id)->assertForbidden();
    }

    public function test_applicants_only_see_their_own_applications(): void
    {
        $job = $this->openJob();
        $mine = $this->applicantWithResume();
        $theirs = $this->applicantWithResume();
        $myApplication = $this->applicationFor($job, $mine);
        $this->applicationFor($this->openJob(), $theirs);

        $this->actingAs($mine[0], 'sanctum')->getJson('/api/applications')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $myApplication->id);
    }

    public function test_recruiters_only_see_applications_to_their_own_jobs(): void
    {
        $recruiter = $this->recruiter();
        $mine = $this->applicationFor($this->openJob($recruiter));
        $this->applicationFor($this->openJob($this->recruiter()));

        $this->actingAs($recruiter, 'sanctum')->getJson('/api/applications')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_recruiters_still_see_applications_for_a_deleted_job(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter, ['title' => 'Gone soon']);
        $application = $this->applicationFor($job);
        $job->delete();

        $this->actingAs($recruiter, 'sanctum')->getJson('/api/applications/'.$application->id)
            ->assertOk()->assertJsonPath('data.job.title', 'Gone soon');
    }

    public function test_the_list_can_be_filtered_and_searched(): void
    {
        $recruiter = $this->recruiter();
        $laravel = $this->openJob($recruiter, ['title' => 'Laravel Developer']);
        $design = $this->openJob($recruiter, ['title' => 'Graphic Designer']);
        $zelda = $this->applicantWithResume(true, ['name' => 'Zelda Zebra', 'email' => 'zelda@example.com']);
        $this->applicationFor($laravel, $zelda);
        $this->applicationFor($design);
        $this->applicationFor($design);
        $this->actingAs($recruiter, 'sanctum');

        $this->getJson('/api/applications?job_id='.$laravel->id)->assertJsonPath('meta.total', 1);
        $this->getJson('/api/applications?search=zebra')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.applicant.name', 'Zelda Zebra');
        $this->getJson('/api/applications?search=zelda@example')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/applications?search=designer')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/applications?status=submitted')->assertJsonPath('meta.total', 3);
        $this->getJson('/api/applications?status=hired')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/applications?status=not-a-status')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/applications?per_page=2&page=2')->assertJsonCount(1, 'data')->assertJsonPath('meta.last_page', 2);
    }

    public function test_applicants_search_their_applications_by_job_title(): void
    {
        $applicant = $this->applicantWithResume();
        $this->applicationFor($this->openJob(null, ['title' => 'Data Analyst']), $applicant);
        $this->applicationFor($this->openJob(null, ['title' => 'QA Engineer']), $applicant);

        $this->actingAs($applicant[0], 'sanctum')->getJson('/api/applications?search=analyst')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.job.title', 'Data Analyst');
    }

    public function test_an_application_is_hidden_from_everyone_who_does_not_belong_to_it(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $application = $this->applicationFor($this->openJob($recruiter), $applicant);

        $this->actingAs($applicant[0], 'sanctum')->getJson('/api/applications/'.$application->id)->assertOk();
        $this->actingAs($recruiter, 'sanctum')->getJson('/api/applications/'.$application->id)->assertOk();

        $this->actingAs($this->applicantWithResume()[0], 'sanctum')->getJson('/api/applications/'.$application->id)->assertNotFound();
        $this->actingAs($this->recruiter(), 'sanctum')->getJson('/api/applications/'.$application->id)->assertNotFound();
        $this->actingAs($recruiter, 'sanctum')->getJson('/api/applications/999999')->assertNotFound();
    }

    public function test_the_recruiter_view_has_the_applicant_notes_and_resume_details(): void
    {
        $recruiter = $this->recruiter();
        $application = $this->applicationFor($this->openJob($recruiter));
        $application->forceFill(['extraction_snapshot' => ['skills' => ['React'], 'summary' => 'Hello', 'verified' => true]])->save();

        $this->actingAs($recruiter, 'sanctum')->getJson('/api/applications/'.$application->id)
            ->assertOk()
            ->assertJsonPath('data.applicant.email', $application->applicantProfile->user->email)
            ->assertJsonPath('data.allowed_next_statuses', ['under_review', 'rejected'])
            ->assertJsonPath('data.can_withdraw', false)
            ->assertJsonPath('data.extraction.skills', ['React'])
            ->assertJsonPath('data.extraction.verified', true)
            ->assertJsonPath('data.extraction.education', [])
            ->assertJsonStructure(['data' => ['history' => [['id', 'from_status', 'to_status', 'changed_by' => ['name', 'role'], 'remarks', 'created_at']], 'notes']]);
    }

    public function test_the_applicant_view_never_includes_notes_or_other_private_data(): void
    {
        $applicant = $this->applicantWithResume();
        $application = $this->applicationFor($this->openJob(), $applicant);

        $this->actingAs($applicant[0], 'sanctum')->getJson('/api/applications/'.$application->id)
            ->assertOk()
            ->assertJsonPath('data.can_withdraw', true)
            ->assertJsonPath('data.allowed_next_statuses', [])
            ->assertJsonCount(1, 'data.history')
            ->assertJsonMissingPath('data.notes')
            ->assertJsonMissingPath('data.extraction')
            ->assertJsonMissingPath('data.applicant');
    }
}