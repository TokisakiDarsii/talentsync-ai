<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Enums\Attendance;
use App\Enums\ScheduleStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\InterviewSchedule;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * Display a recruitment report.
     */
    public function show(Request $request, string $type): JsonResponse
    {
        $this->validateReportType($type);

        $validated = $request->validate([
            'months' => ['sometimes', 'integer', 'in:3,6,12'],
        ]);

        $months = $type === 'monthly-activity'
            ? (int) ($validated['months'] ?? 6)
            : 6;

        $data = $this->buildReport($type, $request->user(), $months);

        return response()->json(['data' => $data]);
    }

    /**
     * Export a recruitment report as CSV.
     */
    public function export(Request $request, string $type): StreamedResponse
    {
        $this->validateReportType($type);

        $months = $type === 'monthly-activity'
            ? (int) $request->validate([
                'months' => ['sometimes', 'integer', 'in:3,6,12'],
            ])['months'] ?? 6
            : 6;

        $data = $this->buildReport($type, $request->user(), $months);

        $filename = $type.'-'.today()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM helps spreadsheet applications display special characters.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, array_column($data['columns'], 'label'));

            foreach ($data['rows'] as $row) {
                $values = [];

                foreach ($data['columns'] as $column) {
                    $values[] = $row[$column['key']] ?? '';
                }

                fputcsv($handle, $values);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Validate the requested report type.
     */
    private function validateReportType(string $type): void
    {
        abort_unless(in_array($type, [
            'applications-per-job',
            'status-distribution',
            'monthly-activity',
            'conversion',
            'interviews',
            'hiring',
        ], true), 404);
    }

    /**
     * Build the selected report.
     */
    private function buildReport(
        string $type,
        User $user,
        int $months = 6
    ): array {
        return match ($type) {
            'applications-per-job' => $this->applicationsPerJob($user),
            'status-distribution' => $this->statusDistribution($user),
            'monthly-activity' => $this->monthlyActivity($user, $months),
            'conversion' => $this->conversionReport($user),
            'interviews' => $this->interviewReport($user),
            'hiring' => $this->hiringReport($user),
        };
    }

    /**
     * Get active applications visible to the current admin or recruiter.
     *
     * Soft-deleted applications are excluded.
     * Applications belonging to soft-deleted jobs are retained.
     */
    private function applicationsFor(User $user): Collection
    {
        $query = Application::query()
            ->with([
                'jobPosting',
                'statusHistories',
            ]);

        if ($user->role === UserRole::Recruiter) {
            $query->whereHas(
                'jobPosting',
                fn ($jobs) => $jobs->where('recruiter_id', $user->id)
            );
        }

        return $query->get();
    }

    /**
     * Get interviews belonging to visible applications.
     */
    private function interviewsFor(User $user): Collection
    {
        $query = InterviewSchedule::query()
            ->with('application');

        $query->whereHas('application', function ($applications) use ($user) {
            if ($user->role === UserRole::Recruiter) {
                $applications->whereHas(
                    'jobPosting',
                    fn ($jobs) => $jobs->where('recruiter_id', $user->id)
                );
            }
        });

        return $query->get();
    }

    /**
     * Check whether an application has reached a particular status.
     *
     * Status history is preferred because the current status alone
     * cannot show all the stages an application previously reached.
     */
    private function reachedStatus(
        Application $application,
        ApplicationStatus $target
    ): bool {
        if ($application->statusHistories->isNotEmpty()) {
            return $application->statusHistories->contains(
                fn ($history) => $history->to_status === $target
            );
        }

        // Fallback for older records without status history.
        return $application->status === $target
            || in_array(
                $target,
                ApplicationStatus::typicalPath($application->status),
                true
            );
    }

    /**
     * Get the first recorded date when an application became hired.
     */
    private function hiredAt(Application $application)
    {
        return $application->statusHistories
            ->filter(
                fn ($history) =>
                    $history->to_status === ApplicationStatus::Hired
            )
            ->sortBy('created_at')
            ->first()
            ?->created_at;
    }

    /**
     * Applications received by job posting.
     */
    private function applicationsPerJob(User $user): array
    {
        $applications = $this->applicationsFor($user);

        $jobsQuery = JobPosting::withTrashed();

        if ($user->role === UserRole::Recruiter) {
            $jobsQuery->where('recruiter_id', $user->id);
        }

        $jobs = $jobsQuery->orderBy('title')->get();

        $grouped = $applications->groupBy('job_posting_id');

        $rows = $jobs->map(function ($job) use ($grouped) {
            $jobApplications = $grouped->get($job->id, collect());

            return [
                'job' => $job->title,
                'applications' => $jobApplications->count(),
                'shortlisted' => $jobApplications->filter(
                    fn ($application) =>
                        $this->reachedStatus(
                            $application,
                            ApplicationStatus::Shortlisted
                        )
                )->count(),
                'hired' => $jobApplications->filter(
                    fn ($application) =>
                        $this->reachedStatus(
                            $application,
                            ApplicationStatus::Hired
                        )
                )->count(),
            ];
        })->values()->all();

        return [
            'columns' => [
                ['key' => 'job', 'label' => 'Job'],
                ['key' => 'applications', 'label' => 'Applications', 'type' => 'number'],
                ['key' => 'shortlisted', 'label' => 'Shortlisted', 'type' => 'number'],
                ['key' => 'hired', 'label' => 'Hired', 'type' => 'number'],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Current application status distribution.
     */
    private function statusDistribution(User $user): array
    {
        $applications = $this->applicationsFor($user);
        $total = $applications->count();

        $rows = collect(ApplicationStatus::cases())
            ->map(function ($status) use ($applications, $total) {
                $count = $applications->filter(
                    fn ($application) => $application->status === $status
                )->count();

                return [
                    'label' => $status->label(),
                    'count' => $count,
                    'share' => $total > 0
                        ? round(($count / $total) * 100, 1)
                        : 0,
                ];
            })
            ->values()
            ->all();

        return [
            'columns' => [
                ['key' => 'label', 'label' => 'Status'],
                ['key' => 'count', 'label' => 'Applications', 'type' => 'number'],
                ['key' => 'share', 'label' => 'Share (%)', 'type' => 'percent'],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Applications, interviews, and hires per month.
     */
    private function monthlyActivity(User $user, int $months): array
    {
        $applications = $this->applicationsFor($user);
        $interviews = $this->interviewsFor($user);

        $now = now();

        $rows = collect(range($months - 1, 0))
            ->map(function ($offset) use (
                $applications,
                $interviews,
                $now
            ) {
                $month = $now->copy()
                    ->startOfMonth()
                    ->subMonths($offset);

                $key = $month->format('Y-m');

                $applicationCount = $applications->filter(
                    fn ($application) =>
                        $application->created_at?->format('Y-m') === $key
                )->count();

                $interviewCount = $interviews->filter(
                    fn ($interview) =>
                        $interview->status === ScheduleStatus::Scheduled
                        && $interview->starts_at?->format('Y-m') === $key
                )->count();

                $hireCount = $applications->filter(
                    fn ($application) =>
                        $this->hiredAt($application)?->format('Y-m') === $key
                )->count();

                return [
                    'month' => $month->format('M Y'),
                    'applications' => $applicationCount,
                    'interviews' => $interviewCount,
                    'hires' => $hireCount,
                ];
            })
            ->values()
            ->all();

        return [
            'columns' => [
                ['key' => 'month', 'label' => 'Month'],
                ['key' => 'applications', 'label' => 'Applications', 'type' => 'number'],
                ['key' => 'interviews', 'label' => 'Interviews', 'type' => 'number'],
                ['key' => 'hires', 'label' => 'Hires', 'type' => 'number'],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Recruitment conversion through the successful application stages.
     */
    private function conversionReport(User $user): array
    {
        $applications = $this->applicationsFor($user);

        $stages = [
            ApplicationStatus::Submitted,
            ApplicationStatus::UnderReview,
            ApplicationStatus::Shortlisted,
            ApplicationStatus::InterviewScheduled,
            ApplicationStatus::InterviewCompleted,
            ApplicationStatus::ForFinalEvaluation,
            ApplicationStatus::Offered,
            ApplicationStatus::Hired,
        ];

        $counts = [];

        foreach ($stages as $stage) {
            $counts[] = $applications->filter(
                fn ($application) =>
                    $this->reachedStatus($application, $stage)
            )->count();
        }

        $rows = [];

        foreach ($stages as $index => $stage) {
            $previousCount = $index === 0
                ? null
                : $counts[$index - 1];

            $conversionRate = $previousCount === null
                ? 100
                : ($previousCount > 0
                    ? round(($counts[$index] / $previousCount) * 100, 1)
                    : 0);

            $rows[] = [
                'stage' => $stage->label(),
                'count' => $counts[$index],
                'conversion_rate' => $conversionRate,
            ];
        }

        return [
            'columns' => [
                ['key' => 'stage', 'label' => 'Stage'],
                ['key' => 'count', 'label' => 'Applications', 'type' => 'number'],
                ['key' => 'conversion_rate', 'label' => 'Conversion (%)', 'type' => 'percent'],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Interview outcomes, including cancelled and pending interviews.
     */
    private function interviewReport(User $user): array
    {
        $interviews = $this->interviewsFor($user);

        $outcomes = [
            [
                'label' => 'Scheduled - Pending',
                'status' => ScheduleStatus::Scheduled,
                'attendance' => Attendance::Pending,
            ],
            [
                'label' => 'Scheduled - Attended',
                'status' => ScheduleStatus::Scheduled,
                'attendance' => Attendance::Attended,
            ],
            [
                'label' => 'Scheduled - No Show',
                'status' => ScheduleStatus::Scheduled,
                'attendance' => Attendance::NoShow,
            ],
            [
                'label' => 'Cancelled',
                'status' => ScheduleStatus::Cancelled,
                'attendance' => null,
            ],
        ];

        $rows = collect($outcomes)
            ->map(function ($outcome) use ($interviews) {
                $count = $interviews->filter(
                    fn ($interview) =>
                        $interview->status === $outcome['status']
                        && (
                            $outcome['attendance'] === null
                            || $interview->attendance === $outcome['attendance']
                        )
                )->count();

                return [
                    'outcome' => $outcome['label'],
                    'count' => $count,
                ];
            })
            ->values()
            ->all();

        return [
            'columns' => [
                ['key' => 'outcome', 'label' => 'Outcome'],
                ['key' => 'count', 'label' => 'Interviews', 'type' => 'number'],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Hiring performance by job posting.
     */
    private function hiringReport(User $user): array
    {
        $applications = $this->applicationsFor($user);

        $jobsQuery = JobPosting::withTrashed();

        if ($user->role === UserRole::Recruiter) {
            $jobsQuery->where('recruiter_id', $user->id);
        }

        $jobs = $jobsQuery->orderBy('title')->get();

        $grouped = $applications->groupBy('job_posting_id');

        $rows = $jobs->map(function ($job) use ($grouped) {
            $jobApplications = $grouped->get($job->id, collect());

            $hiredApplications = $jobApplications->filter(
                fn ($application) =>
                    $this->reachedStatus(
                        $application,
                        ApplicationStatus::Hired
                    )
            );

            $durations = $hiredApplications
                ->map(function ($application) {
                    $hiredAt = $this->hiredAt($application);

                    if (! $hiredAt || ! $application->created_at) {
                        return null;
                    }

                    return $application->created_at->diffInDays($hiredAt);
                })
                ->filter(fn ($days) => $days !== null);

            $averageDays = $durations->isNotEmpty()
                ? round($durations->avg(), 1)
                : null;

            $hireCount = $hiredApplications->count();
            $positions = (int) $job->positions;

            return [
                'job' => $job->title,
                'positions' => $positions,
                'hires' => $hireCount,
                'fill_rate' => $positions > 0
                    ? round(($hireCount / $positions) * 100, 1)
                    : 0,
                'average_days_to_hire' => $averageDays,
            ];
        })->values()->all();

        return [
            'columns' => [
                ['key' => 'job', 'label' => 'Job'],
                ['key' => 'positions', 'label' => 'Positions', 'type' => 'number'],
                ['key' => 'hires', 'label' => 'Hires', 'type' => 'number'],
                ['key' => 'fill_rate', 'label' => 'Fill Rate (%)', 'type' => 'percent'],
                ['key' => 'average_days_to_hire', 'label' => 'Average Days to Hire', 'type' => 'days'],
            ],
            'rows' => $rows,
        ];
    }
}
