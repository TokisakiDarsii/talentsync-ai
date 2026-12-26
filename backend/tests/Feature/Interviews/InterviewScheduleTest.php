<?php

namespace Tests\Feature\Interviews;

use App\Enums\ApplicationStatus;
use App\Enums\ScheduleStatus;
use App\Events\ApplicationStatusChanged;
use App\Events\InterviewCancelled;
use App\Events\InterviewRescheduled;
use App\Events\InterviewScheduled;
use App\Models\Application;
use App\Models\InterviewSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class InterviewScheduleTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    private function day(int $ahead = 3): string
    {
        return now()->addDays($ahead)->format('Y-m-d');
    }

    /** @return array<string, mixed> */
    private function payload(Application $application, array $overrides = []): array
    {
        return array_merge([
            'application_id' => $application->id,
            'start' => $this->day().'T10:00',
            'end' => $this->day().'T11:00',
            'type' => 'video',
            'instructions' => 'Join through the meeting link.',
        ], $overrides);
    }

    private function shortlisted(User $recruiter, ?array $applicant = null, ?\App\Models\JobPosting $job = null): Application
    {
        return $this->applicationFor($job ?? $this->openJob($recruiter), $applicant, ApplicationStatus::Shortlisted);
    }

    private function book(User $recruiter, Application $application, array $overrides = [])
    {
        return $this->actingAs($recruiter, 'sanctum')->postJson('/api/interviews', $this->payload($application, $overrides));
    }

    public function test_scheduling_a_shortlisted_application_creates_the_interview_and_moves_it_on(): void
    {
        Event::fake([InterviewScheduled::class, ApplicationStatusChanged::class]);
        $recruiter = $this->recruiter();
        $application = $this->shortlisted($recruiter);

        $this->book($recruiter, $application)
            ->assertCreated()
            ->assertJsonPath('data.start', $this->day().'T10:00')
            ->assertJsonPath('data.end', $this->day().'T11:00')
            ->assertJsonPath('data.type', 'video')
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.attendance', 'pending')
            ->assertJsonPath('data.job.id', $application->job_posting_id)
            ->assertJsonPath('data.applicant.email', $application->applicantProfile->user->email);

        $this->assertSame(ApplicationStatus::InterviewScheduled, $application->fresh()->status);
        $this->assertDatabaseHas('application_status_histories', [
            'application_id' => $application->id,
            'from_status' => 'shortlisted',
            'to_status' => 'interview_scheduled',
            'changed_by' => $recruiter->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'interview.scheduled', 'user_id' => $recruiter->id]);
        Event::assertDispatched(InterviewScheduled::class);
        Event::assertDispatched(ApplicationStatusChanged::class, fn ($e) => $e->to === ApplicationStatus::InterviewScheduled);
    }

    public function test_an_application_that_already_has_an_interview_can_get_another_without_a_status_change(): void
    {
        $recruiter = $this->recruiter();
        $application = $this->applicationFor($this->openJob($recruiter), null, ApplicationStatus::InterviewScheduled);

        $this->book($recruiter, $application)->assertCreated();

        $this->assertSame(ApplicationStatus::InterviewScheduled, $application->fresh()->status);
        $this->assertSame(1, $application->statusHistories()->where('to_status', 'interview_scheduled')->count());
    }

    public function test_only_shortlisted_applications_of_your_own_jobs_can_be_scheduled(): void
    {
        $recruiter = $this->recruiter();
        $message = 'Only shortlisted applications can be scheduled for an interview.';

        foreach ([ApplicationStatus::Submitted, ApplicationStatus::UnderReview, ApplicationStatus::InterviewCompleted, ApplicationStatus::Hired, ApplicationStatus::Rejected] as $status) {
            $application = $this->applicationFor($this->openJob($recruiter), null, $status);
            $this->book($recruiter, $application)->assertStatus(422)->assertJsonPath('errors.application_id.0', $message);
        }

        $someoneElses = $this->shortlisted($this->recruiter());
        $this->book($recruiter, $someoneElses)->assertStatus(422)->assertJsonPath('errors.application_id.0', $message);
        $this->actingAs($recruiter, 'sanctum')->postJson('/api/interviews', $this->payload($someoneElses, ['application_id' => 999999]))->assertStatus(422);
        $this->assertSame(0, InterviewSchedule::query()->count());
    }

    public function test_only_recruiters_can_schedule(): void
    {
        $application = $this->shortlisted($this->recruiter());

        $this->postJson('/api/interviews', $this->payload($application))->assertUnauthorized();
        $this->actingAs($application->applicantProfile->user, 'sanctum')->postJson('/api/interviews', $this->payload($application))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->postJson('/api/interviews', $this->payload($application))->assertForbidden();
    }

    public function test_the_times_and_fields_are_validated(): void
    {
        $recruiter = $this->recruiter();
        $application = $this->shortlisted($recruiter);
        $cases = [
            'start' => ['start' => now()->subDay()->format('Y-m-d').'T10:00', 'end' => now()->subDay()->format('Y-m-d').'T11:00'],
            'end ' => ['end' => $this->day().'T09:00'],
            'same' => ['end' => $this->day().'T10:00'],
            'next day' => ['end' => $this->day(4).'T01:00'],
            'long' => ['end' => $this->day().'T18:30'],
            'format' => ['start' => '10:00'],
            'impossible date' => ['start' => '2031-02-31T10:00', 'end' => '2031-02-31T11:00'],
            'type' => ['type' => 'carrier pigeon'],
            'instructions' => ['instructions' => str_repeat('a', 1001)],
        ];

        foreach ($cases as $name => $overrides) {
            $this->book($recruiter, $application, $overrides)->assertStatus(422, $name);
        }

        $this->book($recruiter, $application, ['start' => now()->subDay()->format('Y-m-d').'T10:00', 'end' => now()->subDay()->format('Y-m-d').'T11:00'])
            ->assertJsonPath('errors.start.0', 'The interview must start in the future.');
        $this->book($recruiter, $application, ['end' => $this->day().'T09:00'])->assertJsonPath('errors.end.0', 'The end must be after the start.');
        $this->book($recruiter, $application, ['end' => $this->day(4).'T01:00'])->assertJsonPath('errors.end.0', 'The interview must end on the day it starts.');
        $this->book($recruiter, $application, ['end' => $this->day().'T18:30'])->assertJsonPath('errors.end.0', 'An interview can last at most 8 hours.');
        $this->assertSame(0, InterviewSchedule::query()->count());
    }

    public function test_an_eight_hour_interview_is_the_longest_allowed(): void
    {
        $recruiter = $this->recruiter();

        $this->book($recruiter, $this->shortlisted($recruiter), ['start' => $this->day().'T09:00', 'end' => $this->day().'T17:00'])->assertCreated();
    }

    public function test_a_recruiter_cannot_be_double_booked_but_back_to_back_is_fine(): void
    {
        $recruiter = $this->recruiter();
        $this->book($recruiter, $this->shortlisted($recruiter))->assertCreated();

        $this->book($recruiter, $this->shortlisted($recruiter), ['start' => $this->day().'T10:30', 'end' => $this->day().'T11:30'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'You already have an interview during this time (10:00-11:00).');
        $this->book($recruiter, $this->shortlisted($recruiter), ['start' => $this->day().'T09:00', 'end' => $this->day().'T10:30'])->assertStatus(409);
        $this->book($recruiter, $this->shortlisted($recruiter), ['start' => $this->day().'T10:15', 'end' => $this->day().'T10:45'])->assertStatus(409);

        $this->book($recruiter, $this->shortlisted($recruiter), ['start' => $this->day().'T11:00', 'end' => $this->day().'T12:00'])->assertCreated();
        $this->book($recruiter, $this->shortlisted($recruiter), ['start' => $this->day().'T09:00', 'end' => $this->day().'T10:00'])->assertCreated();
    }

    public function test_an_applicant_cannot_be_double_booked_across_different_jobs_and_recruiters_see_no_details(): void
    {
        $applicant = $this->applicantWithResume(true, ['name' => 'Zelda Zebra']);
        $recruiterA = $this->recruiter();
        $recruiterB = $this->recruiter();
        $forA = $this->shortlisted($recruiterA, $applicant);
        $forB = $this->shortlisted($recruiterB, $applicant);

        $this->book($recruiterB, $forB)->assertCreated();

        $response = $this->book($recruiterA, $forA, ['start' => $this->day().'T10:30', 'end' => $this->day().'T11:30'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Zelda Zebra already has another interview during this time.');

        $this->assertStringNotContainsString('10:00', $response->getContent());
        $this->assertSame(ApplicationStatus::Shortlisted, $forA->fresh()->status, 'a refused booking changes nothing');
    }

    public function test_the_same_recruiter_scheduling_the_same_applicant_twice_sees_the_time(): void
    {
        $applicant = $this->applicantWithResume(true, ['name' => 'Zelda Zebra']);
        $recruiter = $this->recruiter();
        $first = $this->shortlisted($recruiter, $applicant);
        $second = $this->shortlisted($recruiter, $applicant, $this->openJob($recruiter));
        $this->book($recruiter, $first)->assertCreated();

        $this->book($recruiter, $second, ['start' => $this->day().'T10:30', 'end' => $this->day().'T11:30'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Zelda Zebra already has an interview during this time (10:00-11:00).');
    }

    public function test_a_cancelled_interview_no_longer_blocks_the_time(): void
    {
        $recruiter = $this->recruiter();
        $id = $this->book($recruiter, $this->shortlisted($recruiter))->assertCreated()->json('data.id');
        $this->patchJson('/api/interviews/'.$id.'/cancel', [])->assertOk();

        $this->book($recruiter, $this->shortlisted($recruiter))->assertCreated();
    }

    public function test_an_interview_can_be_rescheduled_without_clashing_with_itself(): void
    {
        Event::fake([InterviewRescheduled::class]);
        $recruiter = $this->recruiter();
        $application = $this->shortlisted($recruiter);
        $id = $this->book($recruiter, $application)->assertCreated()->json('data.id');
        $this->patchJson('/api/interviews/'.$id.'/attendance', ['attendance' => 'pending'])->assertOk();

        $this->putJson('/api/interviews/'.$id, [
            'start' => $this->day().'T10:30', 'end' => $this->day().'T11:30', 'type' => 'in_person', 'instructions' => 'Main office.',
        ])->assertOk()
            ->assertJsonPath('data.start', $this->day().'T10:30')
            ->assertJsonPath('data.type', 'in_person')
            ->assertJsonPath('data.instructions', 'Main office.');

        Event::assertDispatched(InterviewRescheduled::class, fn ($e) => $e->previousStart === $this->day().'T10:00');
        $this->assertDatabaseHas('audit_logs', ['action' => 'interview.rescheduled', 'user_id' => $recruiter->id]);
        $this->assertSame(ApplicationStatus::InterviewScheduled, $application->fresh()->status);
    }

    public function test_rescheduling_into_a_busy_slot_is_refused_and_leaves_the_interview_alone(): void
    {
        $recruiter = $this->recruiter();
        $this->book($recruiter, $this->shortlisted($recruiter))->assertCreated();
        $id = $this->book($recruiter, $this->shortlisted($recruiter), ['start' => $this->day().'T13:00', 'end' => $this->day().'T14:00'])->json('data.id');

        $this->putJson('/api/interviews/'.$id, ['start' => $this->day().'T10:30', 'end' => $this->day().'T11:30', 'type' => 'video'])->assertStatus(409);

        $this->assertSame($this->day().' 13:00:00', InterviewSchedule::query()->findOrFail($id)->starts_at->format('Y-m-d H:i:s'));
    }

    public function test_rescheduling_resets_the_attendance_record(): void
    {
        $recruiter = $this->recruiter();
        $id = $this->book($recruiter, $this->shortlisted($recruiter))->json('data.id');
        InterviewSchedule::query()->whereKey($id)->update(['starts_at' => now()->subHours(2), 'ends_at' => now()->subHour(), 'attendance' => 'no_show']);

        $this->putJson('/api/interviews/'.$id, ['start' => $this->day().'T10:00', 'end' => $this->day().'T11:00', 'type' => 'phone'])
            ->assertOk()->assertJsonPath('data.attendance', 'pending');
    }

    public function test_a_cancelled_interview_cannot_be_changed_again(): void
    {
        $recruiter = $this->recruiter();
        $id = $this->book($recruiter, $this->shortlisted($recruiter))->json('data.id');
        $this->patchJson('/api/interviews/'.$id.'/cancel', [])->assertOk();

        $this->putJson('/api/interviews/'.$id, ['start' => $this->day(5).'T10:00', 'end' => $this->day(5).'T11:00', 'type' => 'video'])
            ->assertStatus(409)->assertJsonPath('message', 'Only scheduled interviews can be changed.');
        $this->patchJson('/api/interviews/'.$id.'/cancel', [])->assertStatus(409)->assertJsonPath('message', 'This interview is already cancelled.');
        $this->patchJson('/api/interviews/'.$id.'/attendance', ['attendance' => 'attended'])
            ->assertStatus(409)->assertJsonPath('message', 'Attendance can only be recorded for scheduled interviews.');
    }

    public function test_cancelling_keeps_the_reason_and_does_not_touch_the_application_status(): void
    {
        Event::fake([InterviewCancelled::class]);
        $recruiter = $this->recruiter();
        $application = $this->shortlisted($recruiter);
        $id = $this->book($recruiter, $application)->json('data.id');

        $this->patchJson('/api/interviews/'.$id.'/cancel', ['reason' => '  Panel unavailable.  '])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancel_reason', 'Panel unavailable.');

        $this->assertSame(ScheduleStatus::Cancelled, InterviewSchedule::query()->findOrFail($id)->status);
        $this->assertSame(ApplicationStatus::InterviewScheduled, $application->fresh()->status);
        Event::assertDispatched(InterviewCancelled::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'interview.cancelled', 'user_id' => $recruiter->id]);
    }

    public function test_the_cancel_reason_has_a_length_limit(): void
    {
        $recruiter = $this->recruiter();
        $id = $this->book($recruiter, $this->shortlisted($recruiter))->json('data.id');

        $this->patchJson('/api/interviews/'.$id.'/cancel', ['reason' => str_repeat('a', 301)])
            ->assertStatus(422)->assertJsonPath('errors.reason.0', 'The reason may not be greater than 300 characters.');
    }

    public function test_attendance_can_only_be_recorded_once_the_day_has_come(): void
    {
        $recruiter = $this->recruiter();
        $id = $this->book($recruiter, $this->shortlisted($recruiter))->json('data.id');

        $this->patchJson('/api/interviews/'.$id.'/attendance', ['attendance' => 'attended'])
            ->assertStatus(422)->assertJsonPath('errors.attendance.0', 'Attendance can be recorded once the interview day has arrived.');

        InterviewSchedule::query()->whereKey($id)->update(['starts_at' => now()->setTime(8, 0), 'ends_at' => now()->setTime(9, 0)]);

        $this->patchJson('/api/interviews/'.$id.'/attendance', ['attendance' => 'attended'])->assertOk()->assertJsonPath('data.attendance', 'attended');
        $this->patchJson('/api/interviews/'.$id.'/attendance', ['attendance' => 'no_show'])->assertOk()->assertJsonPath('data.attendance', 'no_show');
        $this->patchJson('/api/interviews/'.$id.'/attendance', ['attendance' => 'maybe'])->assertStatus(422)->assertJsonPath('errors.attendance.0', 'The selected attendance is invalid.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'interview.attendance_recorded', 'user_id' => $recruiter->id]);
    }

    public function test_only_the_recruiter_who_booked_it_can_change_an_interview(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $id = $this->book($recruiter, $this->shortlisted($recruiter, $applicant))->json('data.id');
        $stranger = $this->recruiter();
        $change = ['start' => $this->day(5).'T10:00', 'end' => $this->day(5).'T11:00', 'type' => 'video'];

        $this->actingAs($stranger, 'sanctum')->putJson('/api/interviews/'.$id, $change)->assertNotFound();
        $this->actingAs($stranger, 'sanctum')->patchJson('/api/interviews/'.$id.'/cancel', [])->assertNotFound();
        $this->actingAs($stranger, 'sanctum')->patchJson('/api/interviews/'.$id.'/attendance', ['attendance' => 'attended'])->assertNotFound();

        $this->actingAs($applicant[0], 'sanctum')->putJson('/api/interviews/'.$id, $change)->assertForbidden();
        $this->actingAs($applicant[0], 'sanctum')->patchJson('/api/interviews/'.$id.'/cancel', [])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->patchJson('/api/interviews/'.$id.'/cancel', [])->assertForbidden();
        $this->assertSame(ScheduleStatus::Scheduled, InterviewSchedule::query()->findOrFail($id)->status);
    }
}