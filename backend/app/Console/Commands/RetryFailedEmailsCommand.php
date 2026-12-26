<?php

namespace App\Console\Commands;

use App\Enums\EmailStatus;
use App\Jobs\RetryFailedEmails;
use App\Jobs\SendNotificationEmailJob;
use App\Models\EmailLog;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;
use Throwable;

class RetryFailedEmailsCommand extends Command
{
    protected $signature = 'emails:retry-failed';

    protected $description = 'Tries again to send emails that failed (for up to 48 hours, in three rounds).';

    public function handle(): int
    {
        $queued = 0;

        EmailLog::query()
            ->where('status', EmailStatus::Failed->value)
            ->where('attempts', '<', RetryFailedEmails::MAX_ATTEMPTS)
            ->where('created_at', '>=', now()->subHours(48))
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->each(function (EmailLog $log) use (&$queued) {
                if (! $log->notification_id || ! DatabaseNotification::query()->whereKey($log->notification_id)->exists()) {
                    return;
                }

                try {
                    $log->forceFill(['status' => EmailStatus::Queued, 'error' => null])->save();
                    SendNotificationEmailJob::dispatch($log->id);
                    $queued++;
                } catch (Throwable $e) {
                    report($e);
                }
            });

        $this->info("Queued {$queued} email(s) to try again.");

        return self::SUCCESS;
    }
}