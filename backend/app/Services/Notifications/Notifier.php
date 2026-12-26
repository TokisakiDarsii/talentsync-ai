<?php

namespace App\Services\Notifications;

use App\Enums\EmailStatus;
use App\Jobs\SendNotificationEmailJob;
use App\Models\EmailLog;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Throwable;

/**
 * The single place that creates a notification. The in-app notification is written straight away. The email, if any, is
 * queued and logged so it can be retried. Nothing here ever throws: a notification problem must not break the action
 * that caused it.
 */
class Notifier
{
    /**
     * @param  array<string, mixed>  $data  ids only (application_id, interview_id, session_id, job_id, status)
     * @return string|null the notification id, or null if it could not be stored
     */
    public function send(User $user, string $type, string $title, string $body, array $data = [], bool $email = false): ?string
    {
        $notification = new AppNotification($type, $title, $body, $data);
        $notification->id = (string) Str::uuid();

        try {
            $user->notify($notification);
        } catch (Throwable $e) {
            // A live update (or another channel) failed. What matters is whether the notification itself was stored.
            report($e);
        }

        if (! DatabaseNotification::query()->whereKey($notification->id)->exists()) {
            return null;
        }

        if ($email && filled($user->email)) {
            $this->queueEmail($user, $notification);
        }

        return $notification->id;
    }

    private function queueEmail(User $user, AppNotification $notification): void
    {
        try {
            $log = new EmailLog([
                'user_id' => $user->id,
                'to_email' => $user->email,
                'mailable' => 'NotificationMail',
                'subject' => $notification->title,
                'status' => EmailStatus::Queued,
                'attempts' => 0,
                'notification_id' => $notification->id,
            ]);
            $log->save();

            SendNotificationEmailJob::dispatch($log->id);
        } catch (Throwable $e) {
            report($e);
        }
    }
}