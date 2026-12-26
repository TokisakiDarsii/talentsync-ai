<?php

namespace App\Providers;

use App\Events\AiInterviewAbandoned;
use App\Events\AiInterviewReady;
use App\Events\AiInterviewSubmitted;
use App\Events\ApplicationStatusChanged;
use App\Events\ApplicationSubmitted;
use App\Events\ApplicationWithdrawn;
use App\Events\InterviewCancelled;
use App\Events\InterviewRescheduled;
use App\Events\InterviewScheduled;
use App\Services\Notifications\EventNotifications;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class NotificationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $handlers = [
            ApplicationSubmitted::class => 'applicationSubmitted',
            ApplicationStatusChanged::class => 'applicationStatusChanged',
            ApplicationWithdrawn::class => 'applicationWithdrawn',
            InterviewScheduled::class => 'interviewScheduled',
            InterviewRescheduled::class => 'interviewRescheduled',
            InterviewCancelled::class => 'interviewCancelled',
            AiInterviewReady::class => 'aiInterviewReady',
            AiInterviewSubmitted::class => 'aiInterviewSubmitted',
            AiInterviewAbandoned::class => 'aiInterviewAbandoned',
        ];

        foreach ($handlers as $event => $method) {
            Event::listen($event, [EventNotifications::class, $method]);
        }

        // The welcome message and the email verification are one email.
        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {
            return (new MailMessage())
                ->subject('Welcome to RecruitAI: confirm your email')
                ->greeting('Welcome, '.$notifiable->name.'!')
                ->line('Thanks for creating an account. Please confirm your email address so you can apply for jobs.')
                ->action('Confirm email address', $url)
                ->line('If you did not create an account, you can ignore this message.');
        });
    }
}