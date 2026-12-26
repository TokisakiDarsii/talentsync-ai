<?php

namespace App\Console\Commands;

use App\Enums\ScheduleStatus;
use App\Models\InterviewSchedule;
use App\Services\Notifications\Notifier;
use Illuminate\Console\Command;
use Throwable;

class SendInterviewReminders extends Command
{
    protected $signature = 'interviews:send-reminders';

    protected $description = 'Sends the 24-hour and 1-hour interview reminders, once each.';

    public function handle(Notifier $notifier): int
    {
        $sent = 0;

        // [hours before, column that records it, the least notice (in minutes) that still makes a reminder useful]
        foreach ([[24, 'reminded_24h_at', 180], [1, 'reminded_1h_at', 0]] as [$hours, $column, $leadMinutes]) {
            $due = InterviewSchedule::query()
                ->with(['application.jobPosting', 'application.applicantProfile.user', 'recruiter'])
                ->where('status', ScheduleStatus::Scheduled->value)
                ->whereNull($column)
                ->where('starts_at', '>', now()->addMinutes($leadMinutes))
                ->where('starts_at', '<=', now()->addHours($hours))
                // An interview booked inside the window is not "reminded" about straight after it was booked.
                ->whereRaw('created_at < DATE_SUB(starts_at, INTERVAL ? HOUR)', [$hours])
                ->get();

            foreach ($due as $interview) {
                // Whoever marks it first sends it, so two overlapping runs cannot send it twice.
                $claimed = InterviewSchedule::query()->whereKey($interview->id)->whereNull($column)->update([$column => now()]);
                if ($claimed === 0) {
                    continue;
                }

                try {
                    $this->remind($notifier, $interview, $hours);
                    $sent++;
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }

    private function remind(Notifier $notifier, InterviewSchedule $interview, int $hours): void
    {
        $application = $interview->application;
        $job = $application->jobPosting;
        $applicant = $application->applicantProfile->user;
        $data = ['application_id' => $application->id, 'interview_id' => $interview->id, 'job_id' => $job->id];

        $day = $interview->starts_at->format('D, j M Y').' at '.$interview->starts_at->format('H:i');
        $time = $interview->starts_at->format('H:i');

        $own = $hours >= 24
            ? "Your interview for {$job->title} is coming up on {$day} (Philippine time)."
            : "Your interview for {$job->title} starts at {$time} (Philippine time), in about an hour.";
        $staff = $hours >= 24
            ? "Reminder: your interview with {$applicant->name} for {$job->title} is on {$day} (Philippine time)."
            : "Reminder: your interview with {$applicant->name} for {$job->title} starts at {$time} (Philippine time), in about an hour.";

        $notifier->send($applicant, 'interview_reminder', 'Interview reminder', $own, $data, true);

        if ($interview->recruiter !== null) {
            $notifier->send($interview->recruiter, 'interview_reminder', 'Interview reminder', $staff, $data);
        }
    }
}