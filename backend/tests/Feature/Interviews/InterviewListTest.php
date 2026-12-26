<?php

namespace Tests\Feature\Interviews;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\InterviewSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class InterviewListTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    private function interview(User $recruiter, ?array $applicant = null, string $start = '+2 days 10:00', string $end = '+2 days 11:00', array $attributes = []): InterviewSchedule
    {
        $application = $this->applicationFor($this->openJob($recruiter), $applicant, ApplicationStatus::InterviewScheduled);

        return InterviewSchedule::factory()->create(array_merge([
            'application_id' => $application->id,
            'recruiter_id' => $recruiter->id,
            'starts_at' => now()->modify($start),
            'ends_at' => now()->modify($end),
        ], $attributes));
    }

    public function test_guests_and_admins_cannot_list_interviews(): void
    {
        $this->getJson('/api/interviews')->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->create(), 'web')->getJson('/api/interviews')->assertForbidden();
    }

    public function test_a_recruiter_sees_only_their_own_interviews_with_applicant_and_attendance(): void
    {
        $recruiter = $this->recruiter();
        $mine = $this->interview($recruiter);
        $this->interview($this->recruiter());

        $this->actingAs($recruiter, 'web')->getJson('/api/interviews')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('data.0.attendance', 'pending')
            ->assertJsonStructure(['data' => [['id', 'application_id', 'job' => ['id', 'title'], 'start', 'end', 'type', 'instructions', 'status', 'cancel_reason', 'created_at', 'applicant' => ['name', 'email']]]]);
    }

    public function test_an_applicant_sees_only_their_own_interviews_and_never_the_attendance_record(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $mine = $this->interview($recruiter, $applicant, attributes: ['attendance' => 'no_show']);
        $this->interview($recruiter);

        $response = $this->actingAs($applicant[0], 'web')->getJson('/api/interviews')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonMissingPath('data.0.attendance')
            ->assertJsonMissingPath('data.0.applicant');

        $this->assertStringNotContainsString('no_show', $response->getContent());
    }

    public function test_an_applicant_also_sees_a_cancelled_interview_with_the_reason(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $this->interview($recruiter, $applicant, attributes: ['status' => 'cancelled', 'cancel_reason' => 'Panel unavailable.']);

        $this->actingAs($applicant[0], 'web')->getJson('/api/interviews')
            ->assertOk()->assertJsonPath('data.0.status', 'cancelled')->assertJsonPath('data.0.cancel_reason', 'Panel unavailable.');
    }

    public function test_the_calendar_range_includes_both_end_days_and_is_ordered_by_time(): void
    {
        $recruiter = $this->recruiter();
        $late = $this->interview($recruiter, null, '+5 days 15:00', '+5 days 16:00');
        $early = $this->interview($recruiter, null, '+5 days 08:00', '+5 days 09:00');
        $this->interview($recruiter, null, '+4 days 10:00', '+4 days 11:00');
        $this->interview($recruiter, null, '+7 days 10:00', '+7 days 11:00');
        $from = now()->addDays(5)->format('Y-m-d');

        $ids = $this->actingAs($recruiter, 'web')->getJson("/api/interviews?from={$from}&to={$from}")->assertOk()->json('data.*.id');

        $this->assertSame([$early->id, $late->id], $ids);
    }

    public function test_the_range_dates_are_validated(): void
    {
        $this->actingAs($this->recruiter(), 'web')->getJson('/api/interviews?from=yesterday')->assertStatus(422)->assertJsonValidationErrors(['from']);
    }

    public function test_upcoming_lists_only_scheduled_interviews_that_have_not_ended_soonest_first(): void
    {
        $recruiter = $this->recruiter();
        $later = $this->interview($recruiter, null, '+3 days 10:00', '+3 days 11:00');
        $sooner = $this->interview($recruiter, null, '+1 day 10:00', '+1 day 11:00');
        $this->interview($recruiter, null, '-3 days 10:00', '-3 days 11:00');
        $this->interview($recruiter, null, '+2 days 10:00', '+2 days 11:00', ['status' => 'cancelled']);

        $ids = $this->actingAs($recruiter, 'web')->getJson('/api/interviews?upcoming=1&limit=5')->assertOk()->json('data.*.id');

        $this->assertSame([$sooner->id, $later->id], $ids);
        $this->getJson('/api/interviews?upcoming=1&limit=1')->assertJsonCount(1, 'data');
    }

    public function test_an_interview_stays_visible_after_its_job_was_deleted(): void
    {
        $recruiter = $this->recruiter();
        $interview = $this->interview($recruiter);
        $interview->application->jobPosting->delete();

        $this->actingAs($recruiter, 'web')->getJson('/api/interviews')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_times_are_returned_exactly_as_the_wall_clock_in_manila(): void
    {
        $recruiter = $this->recruiter();
        $this->interview($recruiter, null, '+2 days 09:30', '+2 days 10:15');

        $this->actingAs($recruiter, 'web')->getJson('/api/interviews')
            ->assertJsonPath('data.0.start', now()->addDays(2)->format('Y-m-d').'T09:30')
            ->assertJsonPath('data.0.end', now()->addDays(2)->format('Y-m-d').'T10:15');
        $this->assertSame('Asia/Manila', config('app.timezone'));
    }
}