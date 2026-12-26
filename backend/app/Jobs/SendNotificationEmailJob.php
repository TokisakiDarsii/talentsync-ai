<?php

namespace App\Jobs;

use App\Enums\EmailStatus;
use App\Mail\NotificationMail;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Notifications\NotificationLinks;
use App\Support\EmailError;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendNotificationEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Four attempts, a minute, five minutes and fifteen minutes apart. After that the email is marked failed and an
    // hourly command tries again for a while (emails:retry-failed).
    public int $tries = 4;

    public int $timeout = 60;

    public function __construct(public readonly int $emailLogId)
    {
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        $log = EmailLog::query()->find($this->emailLogId);

        // Deleted, or an earlier copy of this job already sent it.
        if ($log === null || $log->status === EmailStatus::Sent) {
            return;
        }

        $notification = $log->notification_id ? DatabaseNotification::query()->find($log->notification_id) : null;
        $user = $log->user_id ? User::query()->find($log->user_id) : null;

        if ($notification === null || $user === null || ! $user->is_active) {
            $this->markFailed($log, 'The email is no longer needed.', true);

            return;
        }

        $content = (array) $notification->data;
        $type = (string) ($content['type'] ?? '');
        $mail = new NotificationMail(
            (string) ($content['title'] ?? $log->subject),
            (string) ($content['body'] ?? ''),
            NotificationLinks::url($user->role->value, $type, (array) ($content['data'] ?? [])),
            NotificationLinks::label($type),
        );

        $log->increment('attempts');

        try {
            Mail::to($log->to_email)->send($mail);
        } catch (Throwable $e) {
            logger()->warning('An email could not be sent.', ['email_log' => $log->id, 'reason' => $e->getMessage()]);
            $log->forceFill(['error' => EmailError::describe($e)])->save();

            throw $e;   // lets the queue try again later
        }

        $log->forceFill(['status' => EmailStatus::Sent, 'sent_at' => now(), 'error' => null])->save();
    }

    // Called when the last attempt failed (or the worker crashed).
    public function failed(?Throwable $exception): void
    {
        $log = EmailLog::query()->find($this->emailLogId);
        if ($log === null || $log->status === EmailStatus::Sent) {
            return;
        }

        $this->markFailed($log, $exception !== null ? EmailError::describe($exception) : 'The message could not be sent.');
    }

    // A final failure is one that trying again cannot fix.
    private function markFailed(EmailLog $log, string $reason, bool $final = false): void
    {
        $log->forceFill([
            'status' => EmailStatus::Failed,
            'error' => $reason,
            'attempts' => $final ? max($log->attempts, RetryFailedEmails::MAX_ATTEMPTS) : $log->attempts,
        ])->save();
    }
}