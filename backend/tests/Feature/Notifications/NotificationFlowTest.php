<?php

namespace Tests\Feature\Notifications;

use App\Enums\ApplicationStatus;
use App\Events\AiInterviewAbandoned;
use App\Events\AiInterviewReady;
use App\Events\AiInterviewSubmitted;
use App\Events\ApplicationStatusChanged;
use App\Events\ApplicationSubmitted;
use App\Events\ApplicationWithdrawn;
use App\Events\InterviewCancelled;
use App\Events\InterviewRescheduled;
use App\Events\InterviewScheduled;
use App\Enums\EmailStatus;
use App\Mail\NotificationMail;
use App\Models\Application;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesAiInterviews;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class NotificationFlowTest extends TestCase
{
    use MakesAiInterviews, MakesRecruitmentData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** @return list<string> */
    private function typesFor(User $user): array
    {
        return $user->notifications()->get()->map(fn ($n) => $n->data['type'])->sort()->values()->all();
    }

    private function latest(User $user, string $type): DatabaseNotification
    {
        return $user->notifications()->get()->first(fn ($n) => $n->data['type'] === $type);
    }

    private function link(string $path): string
    {
        return rtrim((string) config('recruitai.frontend_url'), '/').$path;
    }

    public function test_applying_notifies_the_recruiter_and_confirms_to_the_applicant_by_email(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter, ['title' => 'Backend Developer']);
        [$user, , $resume] = $this->applicantWithResume(true, ['name' => 'Zelda Zebra']);

        $id = $this->actingAs($user, 'web')->postJson('/api/applications', ['job_id' => $job->id, 'resume_id' => $resume->id])
            ->assertCreated()->json('data.id');

        $this->assertSame(['application_submitted'], $this->typesFor($recruiter));
        $this->assertSame(['application_received'], $this->typesFor($user));

        $note = $this->latest($recruiter, 'application_submitted');
        $this->assertSame('Zelda Zebra applied for Backend Developer.', $note->data['body']);
        $this->assertSame(['application_id' => $id, 'job_id' => $job->id], $note->data['data']);

        Mail::assertSent(NotificationMail::class, 1);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($user->email)
            && $m->title === 'Application received'
            && $m->actionUrl === $this->link('/applicant/applications/'.$id));

        $log = EmailLog::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(EmailStatus::Sent, $log->status);
        $this->assertSame(1, EmailLog::query()->count(), 'the recruiter gets no email for a new application');
    }

    public function test_every_status_a_recruiter_sets_is_announced_to_the_applicant_by_notification_and_email(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $application = $this->applicationFor($this->openJob($recruiter, ['title' => 'Backend Developer']), $applicant);
        $this->actingAs($recruiter, 'web');

        $steps = [
            'under_review' => 'Application under review',
            'shortlisted' => 'You have been shortlisted',
            'interview_scheduled' => 'Interview stage',
            'interview_completed' => 'Interview completed',
            'for_final_evaluation' => 'Final evaluation',
            'offered' => 'You have an offer',
            'hired' => 'Welcome aboard',
        ];
        foreach (array_keys($steps) as $status) {
            $this->patchJson('/api/applications/'.$application->id.'/status', ['status' => $status])->assertOk();
        }

        $titles = $applicant[0]->notifications()->get()->map(fn ($n) => $n->data['title'])->all();
        $this->assertEqualsCanonicalizing(array_values($steps), $titles);
        Mail::assertSent(NotificationMail::class, 7);
        $this->assertSame([], $this->typesFor($recruiter), 'the recruiter is not notified of their own actions');
    }

    public function test_a_rejection_is_worded_neutrally_and_the_recruiters_remarks_are_included(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $application = $this->applicationFor($this->openJob($recruiter, ['title' => 'Backend Developer']), $applicant);

        $this->actingAs($recruiter, 'web')->patchJson('/api/applications/'.$application->id.'/status', ['status' => 'rejected', 'remarks' => 'We chose a candidate with more experience.'])->assertOk();

        $note = $this->latest($applicant[0], 'application_status_changed');
        $this->assertSame('rejected', $note->data['data']['status']);
        $this->assertStringContainsString('we will not be moving forward with your application', $note->data['body']);
        $this->assertStringContainsString('Note from the recruiter: We chose a candidate with more experience.', $note->data['body']);
        $this->assertStringNotContainsString('Unfortunately', $note->data['body']);
    }

    public function test_booking_an_interview_sends_one_invitation_and_no_second_status_notification(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume(true, ['name' => 'Zelda Zebra']);
        $application = $this->applicationFor($this->openJob($recruiter, ['title' => 'Backend Developer']), $applicant, ApplicationStatus::Shortlisted);
        $day = now()->addDays(3)->format('Y-m-d');

        $this->actingAs($recruiter, 'web')->postJson('/api/interviews', [
            'application_id' => $application->id, 'start' => $day.'T10:00', 'end' => $day.'T11:00', 'type' => 'video', 'instructions' => 'Join the link.',
        ])->assertCreated();

        $this->assertSame(['interview_scheduled'], $this->typesFor($applicant[0]));
        $body = $this->latest($applicant[0], 'interview_scheduled')->data['body'];
        $this->assertStringContainsString('a video call for Backend Developer', $body);
        $this->assertStringContainsString('at 10:00 (Philippine time)', $body);
        $this->assertStringContainsString('Instructions: Join the link.', $body);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($applicant[0]->email) && $m->title === 'Interview scheduled');
        Mail::assertSent(NotificationMail::class, 1);
    }

    public function test_rescheduling_and_cancelling_notify_the_applicant(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $application = $this->applicationFor($this->openJob($recruiter, ['title' => 'Backend Developer']), $applicant, ApplicationStatus::Shortlisted);
        $day = now()->addDays(3)->format('Y-m-d');
        $this->actingAs($recruiter, 'web');

        $id = $this->postJson('/api/interviews', ['application_id' => $application->id, 'start' => $day.'T10:00', 'end' => $day.'T11:00', 'type' => 'phone'])->json('data.id');
        $this->putJson('/api/interviews/'.$id, ['start' => $day.'T14:00', 'end' => $day.'T15:00', 'type' => 'phone'])->assertOk();
        $this->patchJson('/api/interviews/'.$id.'/cancel', ['reason' => 'Panel unavailable.'])->assertOk();

        $this->assertSame(['interview_cancelled', 'interview_rescheduled', 'interview_scheduled'], $this->typesFor($applicant[0]));

        $moved = $this->latest($applicant[0], 'interview_rescheduled')->data['body'];
        $this->assertStringContainsString('was moved from', $moved);
        $this->assertStringContainsString('10:00', $moved);
        $this->assertStringContainsString('14:00', $moved);

        $cancelled = $this->latest($applicant[0], 'interview_cancelled')->data['body'];
        $this->assertStringContainsString('was cancelled', $cancelled);
        $this->assertStringContainsString('Reason: Panel unavailable.', $cancelled);
        Mail::assertSent(NotificationMail::class, 3);
    }

    public function test_withdrawing_notifies_the_recruiter_without_an_email(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume(true, ['name' => 'Zelda Zebra']);
        $application = $this->applicationFor($this->openJob($recruiter, ['title' => 'Backend Developer']), $applicant);

        $this->actingAs($applicant[0], 'web')->postJson('/api/applications/'.$application->id.'/withdraw')->assertOk();

        $this->assertSame(['application_withdrawn'], $this->typesFor($recruiter));
        $this->assertSame('Zelda Zebra withdrew their application for Backend Developer.', $this->latest($recruiter, 'application_withdrawn')->data['body']);
        $this->assertSame([], $this->typesFor($applicant[0]));
        Mail::assertNothingSent();
    }

    public function test_the_ai_interview_invites_the_applicant_and_tells_the_recruiter_what_happened(): void
    {
        [$recruiter, $applicant, , $session] = $this->readyInterview(1, 0);

        $this->assertSame(['ai_interview_invited'], $this->typesFor($applicant));
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($applicant->email)
            && $m->title === 'AI interview invitation'
            && $m->actionUrl === $this->link('/applicant/ai-interviews/'.$session->id));

        $question = $this->actingAs($applicant, 'sanctum')->postJson('/api/interview-sessions/'.$session->id.'/start')->json('question');
        $this->postJson('/api/interview-sessions/'.$session->id.'/answers', ['question_id' => $question['id'], 'answer' => $this->longAnswer()])->assertOk();
        $this->postJson('/api/interview-sessions/'.$session->id.'/submit')->assertOk();

        $this->assertSame(['ai_interview_submitted'], $this->typesFor($recruiter));
        $this->assertSame($session->id, $this->latest($recruiter, 'ai_interview_submitted')->data['data']['session_id']);
        Mail::assertSent(NotificationMail::class, 1);
    }

    public function test_leaving_an_ai_interview_tells_the_recruiter(): void
    {
        [$recruiter, $applicant, , $session] = $this->readyInterview(1, 0);
        $this->actingAs($applicant, 'sanctum')->postJson('/api/interview-sessions/'.$session->id.'/start')->assertOk();
        $this->postJson('/api/interview-sessions/'.$session->id.'/abandon')->assertOk();

        $this->assertSame(['ai_interview_abandoned'], $this->typesFor($recruiter));
        $this->assertStringContainsString('left the AI interview', $this->latest($recruiter, 'ai_interview_abandoned')->data['body']);
    }

    public function test_a_notification_problem_never_breaks_the_action_that_caused_it(): void
    {
        $this->mock(Notifier::class, fn ($mock) => $mock->shouldReceive('send')->andThrow(new \RuntimeException('boom')));
        $job = $this->openJob();
        [$user, , $resume] = $this->applicantWithResume();

        $this->actingAs($user, 'web')->postJson('/api/applications', ['job_id' => $job->id, 'resume_id' => $resume->id])->assertCreated();

        $this->assertSame(1, Application::query()->count());
    }

    public function test_each_event_has_exactly_one_listener(): void
    {
        foreach ([
            ApplicationSubmitted::class, ApplicationStatusChanged::class, ApplicationWithdrawn::class,
            InterviewScheduled::class, InterviewRescheduled::class, InterviewCancelled::class,
            AiInterviewReady::class, AiInterviewSubmitted::class, AiInterviewAbandoned::class,
        ] as $event) {
            $this->assertCount(1, app('events')->getListeners($event), $event);
        }
    }
}