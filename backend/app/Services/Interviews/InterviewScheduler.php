<?php

namespace App\Services\Interviews;

use App\Enums\ApplicationStatus;
use App\Enums\Attendance;
use App\Enums\ScheduleStatus;
use App\Events\ApplicationStatusChanged;
use App\Events\InterviewCancelled;
use App\Events\InterviewRescheduled;
use App\Events\InterviewScheduled;
use App\Models\Application;
use App\Models\InterviewSchedule;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change that could double-book somebody runs inside a transaction that first locks the recruiter's and the
 * applicant's user rows (always in the same order), so two requests at the same moment cannot both pass the check.
 */
final class InterviewScheduler
{
    public const FORMAT = 'Y-m-d\TH:i';

    public function create(User $recruiter, int $applicationId, CarbonInterface $start, CarbonInterface $end, string $type, ?string $instructions): InterviewSchedule
    {
        $moved = null;

        $schedule = DB::transaction(function () use ($recruiter, $applicationId, $start, $end, $type, $instructions, &$moved) {
            $application = Application::query()->with(['applicantProfile.user', 'jobPosting'])->visibleTo($recruiter)->find($applicationId);
            if ($application === null) {
                throw $this->notEligible();
            }

            $this->lockPeople($recruiter->id, $application->applicantProfile->user_id);

            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [ApplicationStatus::Shortlisted, ApplicationStatus::InterviewScheduled], true)) {
                throw $this->notEligible();
            }

            $this->assertFree($recruiter->id, $application, $start, $end, null);

            $schedule = new InterviewSchedule(['starts_at' => $start, 'ends_at' => $end, 'type' => $type, 'instructions' => $instructions]);
            $schedule->forceFill([
                'application_id' => $locked->id,
                'recruiter_id' => $recruiter->id,
                'status' => ScheduleStatus::Scheduled,
                'attendance' => Attendance::Pending,
            ])->save();

            // Scheduling a shortlisted application moves it on, and the move is written to its history.
            if ($locked->status === ApplicationStatus::Shortlisted) {
                $locked->forceFill(['status' => ApplicationStatus::InterviewScheduled, 'status_changed_at' => now()])->save();
                $locked->statusHistories()->create([
                    'from_status' => ApplicationStatus::Shortlisted,
                    'to_status' => ApplicationStatus::InterviewScheduled,
                    'changed_by' => $recruiter->id,
                    'remarks' => 'Interview scheduled for '.$start->format('Y-m-d H:i').'.',
                ]);
                $moved = $locked;
            }

            return $schedule;
        });

        event(new InterviewScheduled($schedule));
        if ($moved !== null) {
            event(new ApplicationStatusChanged($moved, ApplicationStatus::Shortlisted, ApplicationStatus::InterviewScheduled, $recruiter, null, true));
        }

        return $schedule;
    }

    public function reschedule(User $recruiter, int $id, CarbonInterface $start, CarbonInterface $end, string $type, ?string $instructions): InterviewSchedule
    {
        $previous = '';

        $schedule = DB::transaction(function () use ($recruiter, $id, $start, $end, $type, $instructions, &$previous) {
            $found = InterviewSchedule::query()->with('application.applicantProfile.user')->where('recruiter_id', $recruiter->id)->findOrFail($id);

            $this->lockPeople($recruiter->id, $found->application->applicantProfile->user_id);

            $locked = InterviewSchedule::query()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === ScheduleStatus::Scheduled, 409, 'Only scheduled interviews can be changed.');

            $this->assertFree($recruiter->id, $found->application, $start, $end, $locked->id);

            $previous = $locked->starts_at->format(self::FORMAT);
            $locked->fill(['starts_at' => $start, 'ends_at' => $end, 'type' => $type, 'instructions' => $instructions]);
            $locked->forceFill(['attendance' => Attendance::Pending, 'reminded_24h_at' => null, 'reminded_1h_at' => null])->save();

            return $locked;
        });

        event(new InterviewRescheduled($schedule, $previous));

        return $schedule;
    }

    public function cancel(User $recruiter, int $id, ?string $reason): InterviewSchedule
    {
        $schedule = DB::transaction(function () use ($recruiter, $id, $reason) {
            $found = InterviewSchedule::query()->where('recruiter_id', $recruiter->id)->findOrFail($id);
            $locked = InterviewSchedule::query()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === ScheduleStatus::Scheduled, 409, 'This interview is already cancelled.');

            // Cancelling does not change the application status: the recruiter decides what happens next.
            $locked->forceFill(['status' => ScheduleStatus::Cancelled, 'cancel_reason' => $reason])->save();

            return $locked;
        });

        event(new InterviewCancelled($schedule));

        return $schedule;
    }

    public function recordAttendance(User $recruiter, int $id, string $attendance): InterviewSchedule
    {
        return DB::transaction(function () use ($recruiter, $id, $attendance) {
            $found = InterviewSchedule::query()->where('recruiter_id', $recruiter->id)->findOrFail($id);
            $locked = InterviewSchedule::query()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === ScheduleStatus::Scheduled, 409, 'Attendance can only be recorded for scheduled interviews.');

            if ($attendance !== Attendance::Pending->value && $locked->starts_at->toDateString() > today()->toDateString()) {
                throw ValidationException::withMessages(['attendance' => ['Attendance can be recorded once the interview day has arrived.']]);
            }

            $locked->forceFill(['attendance' => $attendance])->save();

            return $locked;
        });
    }

    private function notEligible(): ValidationException
    {
        return ValidationException::withMessages(['application_id' => ['Only shortlisted applications can be scheduled for an interview.']]);
    }

    private function lockPeople(int ...$userIds): void
    {
        $ids = array_values(array_unique($userIds));
        sort($ids);

        User::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function assertFree(int $recruiterId, Application $application, CarbonInterface $start, CarbonInterface $end, ?int $exceptId): void
    {
        $applicantUserId = $application->applicantProfile->user_id;

        $clashes = InterviewSchedule::query()
            ->with('application.applicantProfile')
            ->where('status', ScheduleStatus::Scheduled->value)
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where(function ($q) use ($recruiterId, $applicantUserId) {
                $q->where('recruiter_id', $recruiterId)
                    ->orWhereHas('application.applicantProfile', fn ($p) => $p->where('user_id', $applicantUserId));
            })
            ->orderBy('starts_at')
            ->get();

        $theirs = $clashes->first(fn (InterviewSchedule $i) => $i->application->applicantProfile->user_id === $applicantUserId);
        if ($theirs !== null) {
            $name = $application->applicantProfile->user->name;

            // Another recruiter's interview is not this recruiter's business: no time and no details.
            abort(409, $theirs->recruiter_id === $recruiterId
                ? "{$name} already has an interview during this time ({$this->range($theirs)})."
                : "{$name} already has another interview during this time.");
        }

        $mine = $clashes->first();
        if ($mine !== null) {
            abort(409, "You already have an interview during this time ({$this->range($mine)}).");
        }
    }

    private function range(InterviewSchedule $interview): string
    {
        return $interview->starts_at->format('H:i').'-'.$interview->ends_at->format('H:i');
    }
}