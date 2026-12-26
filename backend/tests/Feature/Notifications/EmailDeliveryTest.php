<?php

namespace Tests\Feature\Notifications;

use App\Enums\EmailStatus;
use App\Jobs\SendNotificationEmailJob;
use App\Mail\NotificationMail;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Notifications\NotificationLinks;
use App\Services\Notifications\Notifier;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function person(?string $email = null): User
    {
        return User::factory()->applicant()->create([
            'email' => $email ?? fake()->unique()->safeEmail(),
            'name' => 'Zelda Zebra',
        ]);
    }

    private function notifier(): Notifier
    {
        return app(Notifier::class);
    }

    private function failedLog(User $user, array $overrides = []): EmailLog
    {
        $id = $this->notifier()->send($user, 'application_received', 'Application received', 'We received it.', ['application_id' => 5]);

        return EmailLog::query()->create(array_merge([
            'user_id' => $user->id, 'to_email' => $user->email, 'mailable' => 'NotificationMail', 'subject' => 'Application received',
            'status' => EmailStatus::Failed, 'attempts' => 4, 'error' => 'Could not connect to the mail server.', 'notification_id' => $id,
        ], $overrides));
    }

    public function test_an_email_is_sent_and_the_delivery_is_recorded(): void
    {
        Mail::fake();
        $user = $this->person('zelda@example.com');

        $id = $this->notifier()->send($user, 'application_received', 'Application received', 'We received it.', ['application_id' => 5], true);

        $log = EmailLog::query()->firstOrFail();
        $this->assertSame($id, $log->notification_id);
        $this->assertSame(EmailStatus::Sent, $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertSame('zelda@example.com', $log->to_email);
        $this->assertSame('Application received', $log->subject);
        $this->assertNotNull($log->sent_at);
        $this->assertNull($log->error);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo('zelda@example.com') && $m->body === 'We received it.');
    }

    public function test_without_the_email_flag_nothing_is_logged_or_sent(): void
    {
        Mail::fake();

        $id = $this->notifier()->send($this->person(), 'application_submitted', 'New application', 'Body');

        $this->assertNotNull($id);
        $this->assertSame(0, EmailLog::query()->count());
        Mail::assertNothingSent();
    }

    public function test_when_the_mail_server_is_down_the_notification_still_exists_and_the_failure_is_recorded_safely(): void
    {
        config(['mail.default' => 'dead', 'mail.mailers.dead' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 2]]);
        Mail::purge();
        $user = $this->person();

        $id = $this->notifier()->send($user, 'application_received', 'Application received', 'We received it.', ['application_id' => 5], true);

        $this->assertNotNull($id);
        $this->assertDatabaseHas('notifications', ['id' => $id]);
        $log = EmailLog::query()->firstOrFail();
        $this->assertSame(EmailStatus::Failed, $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertSame('Could not connect to the mail server.', $log->error);
        $this->assertStringNotContainsString('127.0.0.1', (string) $log->error);
    }

    public function test_the_hourly_retry_sends_a_failed_email_once_the_server_is_back(): void
    {
        Mail::fake();
        $log = $this->failedLog($this->person());

        $this->artisan('emails:retry-failed')->assertSuccessful();

        $log->refresh();
        $this->assertSame(EmailStatus::Sent, $log->status);
        $this->assertSame(5, $log->attempts);
        Mail::assertSent(NotificationMail::class, 1);
    }

    public function test_the_retry_gives_up_after_three_rounds_two_days_or_when_the_notification_is_gone(): void
    {
        Mail::fake();
        $tooMany = $this->failedLog($this->person(), ['attempts' => 12]);
        $tooOld = $this->failedLog($this->person());
        DB::table('email_logs')->where('id', $tooOld->id)->update(['created_at' => now()->subDays(3)]);
        $gone = $this->failedLog($this->person());
        DB::table('notifications')->where('id', $gone->notification_id)->delete();

        $this->artisan('emails:retry-failed')->assertSuccessful();

        foreach ([$tooMany, $tooOld, $gone] as $log) {
            $this->assertSame(EmailStatus::Failed, $log->fresh()->status);
        }
        Mail::assertNothingSent();
    }

    public function test_an_email_that_was_already_sent_is_never_sent_twice(): void
    {
        Mail::fake();
        $log = $this->failedLog($this->person(), ['status' => EmailStatus::Sent, 'attempts' => 1, 'error' => null]);

        SendNotificationEmailJob::dispatch($log->id);

        Mail::assertNothingSent();
    }

    public function test_an_email_for_a_deactivated_account_is_dropped_and_not_retried(): void
    {
        Mail::fake();
        $user = $this->person('zelda@example.com');
        $user->deactivate();

        $this->notifier()->send($user, 'application_received', 'Application received', 'We received it.', [], true);

        $log = EmailLog::query()->firstOrFail();
        $this->assertSame(EmailStatus::Failed, $log->status);
        $this->assertSame('The email is no longer needed.', $log->error);
        $this->assertGreaterThanOrEqual(12, $log->attempts);
        Mail::assertNothingSent();

        $this->artisan('emails:retry-failed')->assertSuccessful();
        $this->assertSame(EmailStatus::Failed, $log->fresh()->status);
    }

    public function test_a_title_cannot_add_a_header_to_the_message(): void
    {
        Mail::fake();

        $this->notifier()->send($this->person(), 'application_received', "Hello\nBcc: evil@example.com", 'Body', [], true);

        Mail::assertSent(NotificationMail::class, fn (NotificationMail $m) => $m->envelope()->subject === 'Hello Bcc: evil@example.com');
    }

    public function test_the_registration_email_is_a_welcome_and_the_verification_in_one(): void
    {
        $user = $this->person();

        $mail = (new VerifyEmail())->toMail($user);

        $this->assertSame('Welcome to RecruitAI: confirm your email', $mail->subject);
        $this->assertSame('Confirm email address', $mail->actionText);
        $this->assertStringContainsString('/api/email/verify/'.$user->id.'/', $mail->actionUrl);
        $this->assertStringContainsString('signature=', $mail->actionUrl);
    }

    public function test_an_email_button_leads_to_the_same_page_as_the_notification(): void
    {
        $this->assertSame('/recruiter/applications/9', NotificationLinks::path('recruiter', 'application_submitted', ['application_id' => 9]));
        $this->assertSame('/applicant/applications/9', NotificationLinks::path('applicant', 'application_status_changed', ['application_id' => 9]));
        $this->assertSame('/applicant/applications', NotificationLinks::path('applicant', 'application_received', []));
        $this->assertSame('/applicant/interviews', NotificationLinks::path('applicant', 'interview_reminder', ['interview_id' => 3]));
        $this->assertSame('/applicant/ai-interviews/4', NotificationLinks::path('applicant', 'ai_interview_invited', ['session_id' => 4]));
        $this->assertSame('/recruiter/ai-interviews/4', NotificationLinks::path('recruiter', 'ai_interview_submitted', ['session_id' => 4]));
        $this->assertSame('/applicant', NotificationLinks::path('applicant', 'something_new', []));
        $this->assertSame('View application', NotificationLinks::label('application_received'));
        $this->assertSame('View interview details', NotificationLinks::label('interview_cancelled'));
    }
}