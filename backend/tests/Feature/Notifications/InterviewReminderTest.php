<?php

namespace Tests\Feature\Notifications;

use App\Enums\ApplicationStatus;
use App\Mail\NotificationMail;
use App\Models\InterviewSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class InterviewReminderTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    private User $recruiter;

    private User $applicant;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function interview(array $attributes = []): InterviewSchedule
    {
        $this->recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume(true, ['name' => 'Zelda Zebra']);
        $this->applicant = $applicant[0];
        $application = $this->applicationFor($this->openJob($this->recruiter, ['title' => 'Backend Developer']), $applicant, ApplicationStatus::InterviewScheduled);

        return InterviewSchedule::factory()->create(array_merge([
            'application_id' => $application->id,
            'recruiter_id' => $this->recruiter->id,
            'starts_at' => now()->addHours(23),
            'ends_at' => now()->addHours(24),
            'created_at' => now()->subDays(2),
        ], $attributes));
    }

    private function countInterviewReminders(User $user): int
    {
        return $user->notifications()->get()->filter(fn ($n) => $n->data['type'] === 'interview_reminder')->count();
    }

    public function test_the_day_before_reminder_goes_to_both_people_and_only_the_applicant_gets_an_email(): void
    {
        $interview = $this->interview();

        $this->artisan('interviews:send-reminders')->assertSuccessful();

        $this->assertSame(1, $this->countInterviewReminders($this->applicant));
        $this->assertSame(1, $this->countInterviewReminders($this->recruiter));
        $applicantBody = $this->applicant->notifications()->firstOrFail()->data['body'];
        $this->assertStringContainsString('is coming up on', $applicantBody);
        $this->assertStringContainsString($interview->starts_at->format('H:i').' (Philippine time)', $applicantBody);
        $this->assertStringContainsString('Zelda Zebra', $this->recruiter->notifications()->firstOrFail()->data['body']);
        Mail::assertSent(NotificationMail::class, 1);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($this->applicant->email) && $m->title === 'Interview reminder');
        $this->assertNotNull($interview->fresh()->reminded_24h_at);
        $this->assertNull($interview->fresh()->reminded_1h_at);
    }

    public function test_a_reminder_is_only_ever_sent_once(): void
    {
        $this->interview();

        $this->artisan('interviews:send-reminders')->assertSuccessful();
        $this->artisan('interviews:send-reminders')->assertSuccessful();

        $this->assertSame(1, $this->countInterviewReminders($this->applicant));
        Mail::assertSent(NotificationMail::class, 1);
    }

    public function test_an_interview_that_is_still_far_away_gets_nothing(): void
    {
        $this->interview(['starts_at' => now()->addHours(30), 'ends_at' => now()->addHours(31)]);

        $this->artisan('interviews:send-reminders')->assertSuccessful();

        $this->assertSame(0, $this->countInterviewReminders($this->applicant));
    }

    public function test_the_one_hour_reminder_says_so_and_skips_the_day_before_one(): void
    {
        $interview = $this->interview(['starts_at' => now()->addMinutes(50), 'ends_at' => now()->addMinutes(110)]);

        $this->artisan('interviews:send-reminders')->assertSuccessful();

        $this->assertSame(1, $this->countInterviewReminders($this->applicant));
        $this->assertStringContainsString('in about an hour', $this->applicant->notifications()->firstOrFail()->data['body']);
        $this->assertNull($interview->fresh()->reminded_24h_at, 'two hours is too late for a "tomorrow" reminder');
        $this->assertNotNull($interview->fresh()->reminded_1h_at);
    }

    public function test_an_interview_two_hours_away_is_not_reminded_yet(): void
    {
        $this->interview(['starts_at' => now()->addHours(2), 'ends_at' => now()->addHours(3)]);

        $this->artisan('interviews:send-reminders')->assertSuccessful();

        $this->assertSame(0, $this->countInterviewReminders($this->applicant));
    }

    public function test_an_interview_booked_inside_the_window_is_not_reminded_straight_after(): void
    {
        $this->interview(['created_at' => now()]);
        $this->artisan('interviews:send-reminders')->assertSuccessful();
        $this->assertSame(0, $this->countInterviewReminders($this->applicant));

        $this->interview(['starts_at' => now()->addMinutes(50), 'ends_at' => now()->addMinutes(110), 'created_at' => now()->subMinutes(10)]);
        $this->artisan('interviews:send-reminders')->assertSuccessful();
        $this->assertSame(0, $this->countInterviewReminders($this->applicant));
    }

    public function test_cancelled_and_past_interviews_get_nothing(): void
    {
        $this->interview(['status' => 'cancelled']);
        $this->artisan('interviews:send-reminders')->assertSuccessful();
        $this->assertSame(0, $this->countInterviewReminders($this->applicant));

        $this->interview(['starts_at' => now()->subHours(2), 'ends_at' => now()->subHour()]);
        $this->artisan('interviews:send-reminders')->assertSuccessful();
        $this->assertSame(0, $this->countInterviewReminders($this->applicant));
    }

    public function test_an_interview_that_was_already_reminded_is_left_alone(): void
    {
        $this->interview(['reminded_24h_at' => now()->subMinute()]);

        $this->artisan('interviews:send-reminders')->assertSuccessful();

        $this->assertSame(0, $this->countInterviewReminders($this->applicant));
    }

    public function test_moving_an_interview_gives_it_its_reminders_again(): void
    {
        $interview = $this->interview(['reminded_24h_at' => now(), 'reminded_1h_at' => now()]);
        $day = now()->addDays(5)->format('Y-m-d');

        $this->actingAs($this->recruiter, 'web')->putJson('/api/interviews/'.$interview->id, ['start' => $day.'T10:00', 'end' => $day.'T11:00', 'type' => 'video'])->assertOk();

        $fresh = $interview->fresh();
        $this->assertNull($fresh->reminded_24h_at);
        $this->assertNull($fresh->reminded_1h_at);
    }
}