<?php

namespace Tests\Feature\Applications;

use App\Enums\JobStatus;
use App\Events\ApplicationSubmitted;
use App\Models\ApplicantProfile;
use App\Models\Application;
use App\Models\Resume;
use App\Models\ResumeExtraction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class ApplyTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    public function test_an_applicant_can_apply_with_a_parsed_resume(): void
    {
        Event::fake([ApplicationSubmitted::class]);
        $job = $this->openJob();
        [$user, , $resume] = $this->applicantWithResume();

        $this->actingAs($user, 'web')->postJson('/api/applications', [
            'job_id' => $job->id,
            'resume_id' => $resume->id,
            'cover_letter' => '  I am keen to join.  ',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.job_id', $job->id)
            ->assertJsonPath('data.cover_letter', 'I am keen to join.')
            ->assertJsonPath('data.can_withdraw', true)
            ->assertJsonPath('data.allowed_next_statuses', [])
            ->assertJsonMissingPath('data.applicant');

        $application = Application::query()->firstOrFail();
        $this->assertTrue($application->extraction_snapshot['verified']);
        $this->assertArrayHasKey('skills', $application->extraction_snapshot);
        $this->assertDatabaseHas('application_status_histories', [
            'application_id' => $application->id,
            'from_status' => null,
            'to_status' => 'submitted',
            'changed_by' => $user->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'application.submitted', 'user_id' => $user->id]);
        Event::assertDispatched(ApplicationSubmitted::class, fn ($e) => $e->application->is($application));
    }

    public function test_the_cover_letter_is_optional(): void
    {
        $job = $this->openJob();
        [$user, , $resume] = $this->applicantWithResume();

        $this->actingAs($user, 'web')->postJson('/api/applications', ['job_id' => $job->id, 'resume_id' => $resume->id])
            ->assertCreated()->assertJsonPath('data.cover_letter', null);
    }

    public function test_applicants_must_verify_their_email_first(): void
    {
        $job = $this->openJob();
        [$user, , $resume] = $this->applicantWithResume(false);

        $this->actingAs($user, 'web')->postJson('/api/applications', ['job_id' => $job->id, 'resume_id' => $resume->id])
            ->assertForbidden()
            ->assertJsonPath('message', 'Verify your email address before applying.');

        $this->assertSame(0, Application::query()->count());
    }

    public function test_only_applicants_can_apply(): void
    {
        $job = $this->openJob();
        [, , $resume] = $this->applicantWithResume();
        $payload = ['job_id' => $job->id, 'resume_id' => $resume->id];

        $this->postJson('/api/applications', $payload)->assertUnauthorized();
        $this->actingAs($this->recruiter(), 'web')->postJson('/api/applications', $payload)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'web')->postJson('/api/applications', $payload)->assertForbidden();
    }

    public function test_the_job_must_be_open(): void
    {
        [$user, , $resume] = $this->applicantWithResume();
        $this->actingAs($user, 'web');

        $draft = $this->openJob(null, ['status' => JobStatus::Draft]);
        $closed = $this->openJob(null, ['deadline' => now()->subDay()->toDateString()]);
        $deleted = $this->openJob();
        $deleted->delete();

        foreach ([$draft->id, $closed->id, $deleted->id, 999999] as $jobId) {
            $this->postJson('/api/applications', ['job_id' => $jobId, 'resume_id' => $resume->id])
                ->assertStatus(422)
                ->assertJsonPath('message', 'This job is not accepting applications.');
        }

        $this->assertSame(0, Application::query()->count());
    }

    public function test_the_resume_must_be_the_applicants_own_and_parsed(): void
    {
        $job = $this->openJob();
        [$user, $profile] = $this->applicantWithResume();
        [, , $someoneElses] = $this->applicantWithResume();

        $bare = Resume::factory()->create(['applicant_profile_id' => $profile->id]);
        $pending = Resume::factory()->create(['applicant_profile_id' => $profile->id]);
        ResumeExtraction::factory()->create(['resume_id' => $pending->id]);
        $failed = Resume::factory()->create(['applicant_profile_id' => $profile->id]);
        ResumeExtraction::factory()->failed()->create(['resume_id' => $failed->id]);

        $this->actingAs($user, 'web');
        foreach ([$someoneElses->id, $bare->id, $pending->id, $failed->id, 999999] as $resumeId) {
            $this->postJson('/api/applications', ['job_id' => $job->id, 'resume_id' => $resumeId])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['resume_id']);
        }

        $this->assertSame(0, Application::query()->count());
    }

    public function test_applying_twice_is_a_conflict_even_after_withdrawing(): void
    {
        $job = $this->openJob();
        [$user, , $resume] = $this->applicantWithResume();
        $payload = ['job_id' => $job->id, 'resume_id' => $resume->id];
        $this->actingAs($user, 'web');

        $id = $this->postJson('/api/applications', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/applications', $payload)->assertStatus(409)
            ->assertJsonPath('message', 'You have already applied for this job.');

        $this->postJson('/api/applications/'.$id.'/withdraw')->assertOk();
        $this->postJson('/api/applications', $payload)->assertStatus(409);

        $this->assertSame(1, Application::query()->count());
    }

    public function test_both_ids_are_required(): void
    {
        $this->actingAs($this->applicantWithResume()[0], 'web')->postJson('/api/applications', [])
            ->assertStatus(422)->assertJsonValidationErrors(['job_id', 'resume_id']);
    }

    public function test_a_cover_letter_has_a_length_limit(): void
    {
        $job = $this->openJob();
        [$user, , $resume] = $this->applicantWithResume();

        $this->actingAs($user, 'web')->postJson('/api/applications', [
            'job_id' => $job->id, 'resume_id' => $resume->id, 'cover_letter' => str_repeat('a', 1001),
        ])->assertStatus(422)->assertJsonValidationErrors(['cover_letter']);
    }

    public function test_a_user_without_a_profile_row_can_still_apply_once_they_have_a_resume(): void
    {
        $job = $this->openJob();
        [$user, $profile, $resume] = $this->applicantWithResume();
        ApplicantProfile::query()->whereKey($profile->id)->first();

        $this->actingAs($user, 'web')->postJson('/api/applications', ['job_id' => $job->id, 'resume_id' => $resume->id])
            ->assertCreated();
    }
}