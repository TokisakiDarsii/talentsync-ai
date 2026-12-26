<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\ScheduleStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\InterviewSchedule;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user->role;

        $applicationsQuery = Application::query()
            ->with([
                'jobPosting',
                'applicantProfile.user',
                'statusHistories',
            ]);

        $jobsQuery = JobPosting::query();

        if ($role === UserRole::Recruiter) {
            $jobsQuery->where('recruiter_id', $user->id);

            $applicationsQuery->whereHas(
                'jobPosting',
                fn ($query) => $query->where('recruiter_id', $user->id)
            );
        } elseif ($role === UserRole::Applicant) {
            $applicationsQuery->whereHas(
                'applicantProfile',
                fn ($query) => $query->where('user_id', $user->id)
            );
        }

        $applications = $applicationsQuery->get();

        $jobs = $role === UserRole::Applicant
            ? collect()
            : $jobsQuery->get();

        $applicationIds = $applications->pluck('id');

        $interviews = InterviewSchedule::query()
            ->with([
                'application.jobPosting',
                'application.applicantProfile.user',
            ])
            ->whereIn('application_id', $applicationIds)
            ->get();

        $now = now();

        $upcoming = $interviews
            ->filter(fn ($interview) =>
                $interview->status === ScheduleStatus::Scheduled
                && $interview->ends_at > $now
            )
            ->sortBy('starts_at')
            ->values();

        $countStatus = fn (ApplicationStatus $status) =>
            $applications->filter(fn ($application) =>
                $application->status === $status
            )->count();

        $hired = $countStatus(ApplicationStatus::Hired);

        if ($role === UserRole::Admin) {
            $stats = [
                'total_users' => User::count(),
                'recruiters' => User::where('role', UserRole::Recruiter->value)->count(),
                'applicants' => User::where('role', UserRole::Applicant->value)->count(),
                'job_postings' => JobPosting::count(),
                'active_vacancies' => $jobs->filter(fn ($job) =>
                    $job->status === JobStatus::Published
                    && $job->deadline?->toDateString() >= today()->toDateString()
                )->count(),
                'applications' => $applications->count(),
                'hired' => $hired,
            ];
        } elseif ($role === UserRole::Recruiter) {
            $stats = [
                'active_jobs' => $jobs->filter(fn ($job) =>
                    $job->status === JobStatus::Published
                    && $job->deadline?->toDateString() >= today()->toDateString()
                )->count(),
                'applications' => $applications->count(),
                'under_review' => $countStatus(ApplicationStatus::UnderReview),
                'shortlisted' => $countStatus(ApplicationStatus::Shortlisted),
                'upcoming_interviews' => $upcoming->count(),
                'hired' => $hired,
            ];
        } else {
            $stats = [
                'applications' => $applications->count(),
                'active_applications' => $applications->filter(fn ($application) =>
                    ! in_array($application->status, [
                        ApplicationStatus::Hired,
                        ApplicationStatus::Rejected,
                        ApplicationStatus::Withdrawn,
                    ], true)
                )->count(),
                'upcoming_interviews' => $upcoming->count(),
                'offers' => $countStatus(ApplicationStatus::Offered) + $hired,
            ];
        }

        $data = [
            'role' => $role->value,
            'stats' => $stats,
            'upcoming_interviews' => $upcoming
                ->take(5)
                ->map(function ($interview) use ($role) {
                    $application = $interview->application;

                    $item = [
                        'id' => $interview->id,
                        'start' => $interview->starts_at?->format('Y-m-d\TH:i'),
                        'end' => $interview->ends_at?->format('Y-m-d\TH:i'),
                        'type' => $interview->type->value,
                        'job' => [
                            'id' => $application->jobPosting?->id,
                            'title' => $application->jobPosting?->title,
                        ],
                    ];

                    if ($role !== UserRole::Applicant) {
                        $item['applicant'] = [
                            'name' => $application->applicantProfile?->user?->name,
                        ];
                    }

                    return $item;
                })
                ->values(),
        ];

        if ($role !== UserRole::Applicant) {
            $distribution = collect(ApplicationStatus::cases())
                ->map(function ($status) use ($applications) {
                    $count = $applications->filter(
                        fn ($application) => $application->status === $status
                    )->count();

                    return [
                        'status' => $status->value,
                        'label' => $status->label(),
                        'count' => $count,
                        'share' => $applications->isEmpty()
                            ? null
                            : round(($count / $applications->count()) * 100, 1),
                    ];
                })
                ->filter(fn ($row) => $row['count'] > 0)
                ->values();

            $monthly = collect(range(5, 0))
                ->map(function ($offset) use ($applications, $interviews, $now) {
                    $month = $now->copy()->startOfMonth()->subMonths($offset);
                    $key = $month->format('Y-m');

                    return [
                        'month' => $month->format('M Y'),
                        'applications' => $applications->filter(
                            fn ($application) => $application->created_at?->format('Y-m') === $key
                        )->count(),
                        'interviews' => $interviews->filter(
                            fn ($interview) =>
                                $interview->status === ScheduleStatus::Scheduled
                                && $interview->starts_at?->format('Y-m') === $key
                        )->count(),
                        'hires' => $applications->filter(
                            fn ($application) => $application->statusHistories->contains(
                                fn ($history) =>
                                    $history->to_status === ApplicationStatus::Hired
                                    && $history->created_at?->format('Y-m') === $key
                            )
                        )->count(),
                    ];
                })
                ->values();

            $data['charts'] = [
                'status_distribution' => $distribution,
                'monthly' => $monthly,
            ];
        }

        return response()->json(['data' => $data]);
    }
}
