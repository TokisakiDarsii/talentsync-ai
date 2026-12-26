<?php

namespace App\Services\Notifications;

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
use App\Models\Application;
use App\Models\InterviewSchedule;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Turns the application's events into notifications. Every handler is wrapped so that a notification problem can never
 * break the action that caused it.
 */
class EventNotifications
{
    private const KINDS = ['video' => 'a video call', 'phone' => 'a phone call', 'in_person' => 'an in-person interview'];

    public function __construct(private readonly Notifier $notifier)
    {
    }

    public function applicationSubmitted(ApplicationSubmitted $event): void
    {
        $this->guard(function () use ($event) {
            $application = $this->loaded($event->application);
            $job = $application->jobPosting;
            $applicant = $application->applicantProfile->user;
            $data = ['application_id' => $application->id, 'job_id' => $job->id];

            if ($job->recruiter !== null) {
                $this->notifier->send($job->recruiter, 'application_submitted', 'New application', "{$applicant->name} applied for {$job->title}.", $data);
            }

            $this->notifier->send(
                $applicant,
                'application_received',
                'Application received',
                "We received your application for {$job->title}. You will be notified here and by email when its status changes.",
                $data,
                true,
            );
        });
    }

    public function applicationStatusChanged(ApplicationStatusChanged $event): void
    {
        // Booking an interview is announced by the interview invitation instead.
        if ($event->viaInterview) {
            return;
        }

        $this->guard(function () use ($event) {
            $application = $this->loaded($event->application);
            $job = $application->jobPosting;
            [$title, $body] = $this->statusCopy($event->to, $job->title);

            if (filled($event->remarks)) {
                $body .= ' Note from the recruiter: '.trim((string) $event->remarks);
            }

            $this->notifier->send(
                $application->applicantProfile->user,
                'application_status_changed',
                $title,
                $body,
                ['application_id' => $application->id, 'job_id' => $job->id, 'status' => $event->to->value],
                true,
            );
        });
    }

    public function applicationWithdrawn(ApplicationWithdrawn $event): void
    {
        $this->guard(function () use ($event) {
            $application = $this->loaded($event->application);
            $job = $application->jobPosting;

            if ($job->recruiter !== null) {
                $this->notifier->send(
                    $job->recruiter,
                    'application_withdrawn',
                    'Application withdrawn',
                    "{$application->applicantProfile->user->name} withdrew their application for {$job->title}.",
                    ['application_id' => $application->id, 'job_id' => $job->id],
                );
            }
        });
    }

    public function interviewScheduled(InterviewScheduled $event): void
    {
        $this->guard(function () use ($event) {
            [$application, $job, $data] = $this->interview($event->schedule);
            $kind = self::KINDS[$event->schedule->type->value] ?? 'an interview';
            $body = "You are invited to {$kind} for {$job->title} on {$this->when($event->schedule->starts_at)} (Philippine time).";
            if (filled($event->schedule->instructions)) {
                $body .= ' Instructions: '.$event->schedule->instructions;
            }

            $this->notifier->send($application->applicantProfile->user, 'interview_scheduled', 'Interview scheduled', $body, $data, true);
        });
    }

    public function interviewRescheduled(InterviewRescheduled $event): void
    {
        $this->guard(function () use ($event) {
            [$application, $job, $data] = $this->interview($event->schedule);
            $before = Carbon::createFromFormat('Y-m-d\TH:i', $event->previousStart, config('app.timezone'));

            $this->notifier->send(
                $application->applicantProfile->user,
                'interview_rescheduled',
                'Interview rescheduled',
                "Your interview for {$job->title} was moved from {$this->when($before)} to {$this->when($event->schedule->starts_at)} (Philippine time).",
                $data,
                true,
            );
        });
    }

    public function interviewCancelled(InterviewCancelled $event): void
    {
        $this->guard(function () use ($event) {
            [$application, $job, $data] = $this->interview($event->schedule);
            $body = "Your interview for {$job->title} on {$this->when($event->schedule->starts_at)} was cancelled.";
            if (filled($event->schedule->cancel_reason)) {
                $body .= ' Reason: '.$event->schedule->cancel_reason;
            }

            $this->notifier->send($application->applicantProfile->user, 'interview_cancelled', 'Interview cancelled', $body, $data, true);
        });
    }

    public function aiInterviewReady(AiInterviewReady $event): void
    {
        $this->guard(function () use ($event) {
            $application = $this->loaded($event->session->application);
            $job = $application->jobPosting;

            $this->notifier->send(
                $application->applicantProfile->user,
                'ai_interview_invited',
                'AI interview invitation',
                "You are invited to take a short written AI-assisted interview for {$job->title}. It can only be taken once, in one sitting, and cannot be resumed once you start.",
                ['application_id' => $application->id, 'session_id' => $event->session->id, 'job_id' => $job->id],
                true,
            );
        });
    }

    public function aiInterviewSubmitted(AiInterviewSubmitted $event): void
    {
        $this->guard(function () use ($event) {
            $application = $this->loaded($event->session->application);
            $job = $application->jobPosting;

            if ($job->recruiter !== null) {
                $this->notifier->send(
                    $job->recruiter,
                    'ai_interview_submitted',
                    'AI interview submitted',
                    "{$application->applicantProfile->user->name} submitted the AI interview for {$job->title}.",
                    ['application_id' => $application->id, 'session_id' => $event->session->id, 'job_id' => $job->id],
                );
            }
        });
    }

    public function aiInterviewAbandoned(AiInterviewAbandoned $event): void
    {
        $this->guard(function () use ($event) {
            $application = $this->loaded($event->session->application);
            $job = $application->jobPosting;

            if ($job->recruiter !== null) {
                $this->notifier->send(
                    $job->recruiter,
                    'ai_interview_abandoned',
                    'AI interview ended early',
                    "{$application->applicantProfile->user->name} left the AI interview for {$job->title} before finishing.",
                    ['application_id' => $application->id, 'session_id' => $event->session->id, 'job_id' => $job->id],
                );
            }
        });
    }

    /** @return array{0: string, 1: string} title and body */
    private function statusCopy(ApplicationStatus $to, string $job): array
    {
        return match ($to) {
            ApplicationStatus::UnderReview => ['Application under review', "Your application for {$job} is now under review."],
            ApplicationStatus::Shortlisted => ['You have been shortlisted', "Good news: you have been shortlisted for {$job}."],
            ApplicationStatus::InterviewScheduled => ['Interview stage', "Your application for {$job} has moved to the interview stage. Interview details will follow."],
            ApplicationStatus::InterviewCompleted => ['Interview completed', "Thank you for interviewing for {$job}. We are reviewing the results."],
            ApplicationStatus::ForFinalEvaluation => ['Final evaluation', "Your application for {$job} is in final evaluation."],
            ApplicationStatus::Offered => ['You have an offer', "Congratulations! You have received an offer for {$job}. Open your application for details."],
            ApplicationStatus::Hired => ['Welcome aboard', "Congratulations! You have been hired for {$job}."],
            ApplicationStatus::Rejected => ['Application update', "Thank you for your interest in {$job}. After careful review, we will not be moving forward with your application."],
            default => ['Application update', "Your application for {$job} was updated."],
        };
    }

    private function loaded(Application $application): Application
    {
        return $application->loadMissing(['jobPosting.recruiter', 'applicantProfile.user']);
    }

    /** @return array{0: Application, 1: \App\Models\JobPosting, 2: array<string, int>} */
    private function interview(InterviewSchedule $schedule): array
    {
        $application = $this->loaded($schedule->application);

        return [$application, $application->jobPosting, [
            'application_id' => $application->id,
            'interview_id' => $schedule->id,
            'job_id' => $application->jobPosting->id,
        ]];
    }

    private function when(CarbonInterface $time): string
    {
        return $time->format('D, j M Y').' at '.$time->format('H:i');
    }

    private function guard(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}