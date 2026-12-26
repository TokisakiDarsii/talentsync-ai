<?php

namespace Tests\Feature\Applications;

use App\Enums\ApplicationStatus;
use App\Events\ApplicationStatusChanged;
use App\Events\ApplicationWithdrawn;
use App\Models\User;
use App\Models\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class StatusFlowTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    private function updateApplicationStatus(User $user, int $id, string $status, ?string $remarks = null)
    {
        return $this->actingAs($user, 'sanctum')->patchJson('/api/applications/'.$id.'/status', array_filter(['status' => $status, 'remarks' => $remarks]));
    }

    public function test_a_recruiter_moves_an_application_forward_and_it_is_recorded(): void
    {
        Event::fake([ApplicationStatusChanged::class]);
        $recruiter = $this->recruiter();
        $application = $this->applicationFor($this->openJob($recruiter));

        $this->updateApplicationStatus($recruiter, $application->id, 'under_review', 'Looks promising')
            ->assertOk()
            ->assertJsonPath('data.status', 'under_review')
            ->assertJsonPath('data.allowed_next_statuses', ['shortlisted', 'rejected'])
            ->assertJsonCount(2, 'data.history')
            ->assertJsonPath('data.history.1.from_status', 'submitted')
            ->assertJsonPath('data.history.1.to_status', 'under_review')
            ->assertJsonPath('data.history.1.remarks', 'Looks promising')
            ->assertJsonPath('data.history.1.changed_by.name', $recruiter->name)
            ->assertJsonPath('data.history.1.changed_by.role', 'recruiter');

        $this->assertSame(ApplicationStatus::UnderReview, $application->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'application.status_changed', 'user_id' => $recruiter->id]);
        Event::assertDispatched(
            ApplicationStatusChanged::class,
            fn ($e) => $e->from === ApplicationStatus::Submitted && $e->to === ApplicationStatus::UnderReview && $e->remarks === 'Looks promising',
        );
    }

    public function test_steps_cannot_be_skipped_or_undone(): void
    {
        $recruiter = $this->recruiter();
        $application = $this->applicationFor($this->openJob($recruiter), null, ApplicationStatus::UnderReview);

        $this->updateApplicationStatus($recruiter, $application->id, 'offered')->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->updateApplicationStatus($recruiter, $application->id, 'submitted')->assertStatus(422);
        $this->updateApplicationStatus($recruiter, $application->id, 'withdrawn')->assertStatus(422);
        $this->updateApplicationStatus($recruiter, $application->id, 'under_review')->assertStatus(422);

        $this->assertSame(ApplicationStatus::UnderReview, $application->fresh()->status);
        $this->assertSame(2, $application->statusHistories()->count());
    }

    public function test_finished_applications_cannot_change(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter);

        foreach ([ApplicationStatus::Hired, ApplicationStatus::Rejected, ApplicationStatus::Withdrawn] as $final) {
            $application = $this->applicationFor($job, null, $final);

            $this->updateApplicationStatus($recruiter, $application->id, 'under_review')->assertStatus(422);
            $this->updateApplicationStatus($recruiter, $application->id, 'rejected')->assertStatus(422);
            $this->assertSame($final, $application->fresh()->status);
        }
    }

    public function test_an_application_can_be_rejected_from_every_active_status(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter);

        foreach ([
            ApplicationStatus::Submitted, ApplicationStatus::UnderReview, ApplicationStatus::Shortlisted,
            ApplicationStatus::InterviewScheduled, ApplicationStatus::InterviewCompleted,
            ApplicationStatus::ForFinalEvaluation, ApplicationStatus::Offered,
        ] as $status) {
            $application = $this->applicationFor($job, null, $status);

            $this->updateApplicationStatus($recruiter, $application->id, 'rejected', 'Not a fit')->assertOk()->assertJsonPath('data.status', 'rejected');
        }
    }

    public function test_the_whole_pipeline_can_be_walked_to_hired(): void
    {
        $recruiter = $this->recruiter();
        $application = $this->applicationFor($this->openJob($recruiter));

        foreach (['under_review', 'shortlisted', 'interview_scheduled', 'interview_completed', 'for_final_evaluation', 'offered', 'hired'] as $status) {
            $this->updateApplicationStatus($recruiter, $application->id, $status)->assertOk();
        }

        $this->assertSame(ApplicationStatus::Hired, $application->fresh()->status);
        $this->assertSame(8, $application->statusHistories()->count());
    }

    public function test_remarks_and_status_are_validated(): void
    {
        $recruiter = $this->recruiter();
        $application = $this->applicationFor($this->openJob($recruiter));

        $this->updateApplicationStatus($recruiter, $application->id, 'under_review', str_repeat('a', 501))->assertStatus(422)->assertJsonValidationErrors(['remarks']);
        $this->updateApplicationStatus($recruiter, $application->id, 'not-a-status')->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->actingAs($recruiter, 'sanctum')->patchJson('/api/applications/'.$application->id.'/status', [])->assertStatus(422)->assertJsonValidationErrors(['status']);
    }

    public function test_only_the_recruiter_who_owns_the_job_can_change_the_status(): void
    {
        $application = $this->applicationFor($this->openJob());

        $this->updateApplicationStatus($this->recruiter(), $application->id, 'under_review')->assertNotFound();
        $this->updateApplicationStatus($application->applicantProfile->user, $application->id, 'under_review')->assertForbidden();
        $this->updateApplicationStatus(User::factory()->admin()->create(), $application->id, 'under_review')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->patchJson('/api/applications/'.$application->id.'/status', ['status' => 'under_review'])->assertUnauthorized();
        
        $this->assertSame(ApplicationStatus::Submitted, $application->fresh()->status);
    }

    public function test_an_applicant_can_withdraw_early_in_the_process(): void
    {
        Event::fake([ApplicationWithdrawn::class]);
        $job = $this->openJob();

        foreach ([ApplicationStatus::Submitted, ApplicationStatus::UnderReview, ApplicationStatus::Shortlisted, ApplicationStatus::InterviewScheduled] as $status) {
            $applicant = $this->applicantWithResume();
            $application = $this->applicationFor($job, $applicant, $status);

        $this->assertDatabaseHas('applicant_profiles', [
            'id' => $application->applicant_profile_id,
            'user_id' => $applicant[0]->id,
        ]);

        $this->assertTrue(
            Application::query()
                ->visibleTo($applicant[0])
                ->whereKey($application->id)
                ->exists(),
            'The applicant cannot see their own application through visibleTo().'
        );

        $response = $this->actingAs($applicant[0], 'sanctum')
            ->postJson('/api/applications/'.$application->id.'/withdraw');

        $response->assertOk()
            ->assertJsonPath('data.status', 'withdrawn')
            ->assertJsonPath('data.can_withdraw', false);


        Event::assertDispatched(
            ApplicationWithdrawn::class,
            fn ($e) => $e->application->is($application)
        );
    }
}
    public function test_an_application_cannot_be_withdrawn_late_or_twice(): void
    {
        $job = $this->openJob();

        foreach ([
            ApplicationStatus::InterviewCompleted, ApplicationStatus::ForFinalEvaluation, ApplicationStatus::Offered,
            ApplicationStatus::Hired, ApplicationStatus::Rejected, ApplicationStatus::Withdrawn,
        ] as $status) {
            $applicant = $this->applicantWithResume();
            $application = $this->applicationFor($job, $applicant, $status);

            $this->actingAs($applicant[0], 'sanctum')->postJson('/api/applications/'.$application->id.'/withdraw')
                ->assertStatus(409)
                ->assertJsonPath('message', 'This application can no longer be withdrawn.');
        }
    }

    public function test_only_the_applicant_can_withdraw_their_application(): void
    {
        $applicant = $this->applicantWithResume();
        $application = $this->applicationFor($this->openJob(), $applicant);

        $this->actingAs($this->applicantWithResume()[0], 'sanctum')
            ->postJson('/api/applications/'.$application->id.'/withdraw')
            ->assertNotFound();

        $this->actingAs($this->recruiter(), 'sanctum')
            ->postJson('/api/applications/'.$application->id.'/withdraw')
            ->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->postJson('/api/applications/'.$application->id.'/withdraw')
            ->assertUnauthorized();

        $this->assertSame(ApplicationStatus::Submitted, $application->fresh()->status);
    }
}

