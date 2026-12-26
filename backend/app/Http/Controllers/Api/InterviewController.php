<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Interviews\AttendanceRequest;
use App\Http\Requests\Interviews\CancelInterviewRequest;
use App\Http\Requests\Interviews\InterviewRequest;
use App\Http\Resources\InterviewResource;
use App\Models\InterviewSchedule;
use App\Services\AuditLogger;
use App\Services\Interviews\InterviewScheduler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InterviewController extends Controller
{
    private const WITH = ['application.jobPosting', 'application.applicantProfile.user'];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'upcoming' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $query = InterviewSchedule::query()->with(self::WITH)->visibleTo($request->user());

        if ($request->boolean('upcoming')) {
            $query->where('status', 'scheduled')
                ->where('ends_at', '>', now())
                ->orderBy('starts_at')
                ->limit((int) $request->query('limit', 5));
        } else {
            $query->when($request->query('from'), fn ($q, $from) => $q->whereDate('starts_at', '>=', $from))
                ->when($request->query('to'), fn ($q, $to) => $q->whereDate('starts_at', '<=', $to))
                ->orderBy('starts_at')
                ->limit(500);
        }

        return response()->json(['data' => InterviewResource::collection($query->get())->resolve($request)]);
    }

    public function store(InterviewRequest $request, InterviewScheduler $scheduler, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $schedule = $scheduler->create(
            $user,
            (int) $request->validated('application_id'),
            $request->startAt(),
            $request->endAt(),
            $request->validated('type'),
            $request->validated('instructions') ?: null,
        );

        $audit->record('interview.scheduled', $user, $schedule->application, [], ['interview_id' => $schedule->id, 'start' => $schedule->starts_at->format('Y-m-d H:i')]);

        return response()->json(['data' => $this->present($schedule, $request)], 201);
    }

    public function update(InterviewRequest $request, InterviewScheduler $scheduler, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $schedule = $scheduler->reschedule(
            $user,
            $id,
            $request->startAt(),
            $request->endAt(),
            $request->validated('type'),
            $request->validated('instructions') ?: null,
        );

        $audit->record('interview.rescheduled', $user, $schedule->application, [], ['interview_id' => $schedule->id, 'start' => $schedule->starts_at->format('Y-m-d H:i')]);

        return response()->json(['data' => $this->present($schedule, $request)]);
    }

    public function cancel(CancelInterviewRequest $request, InterviewScheduler $scheduler, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $schedule = $scheduler->cancel($user, $id, $request->validated('reason') ?: null);

        $audit->record('interview.cancelled', $user, $schedule->application, [], ['interview_id' => $schedule->id]);

        return response()->json(['data' => $this->present($schedule, $request)]);
    }

    public function attendance(AttendanceRequest $request, InterviewScheduler $scheduler, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $schedule = $scheduler->recordAttendance($user, $id, $request->validated('attendance'));

        $audit->record('interview.attendance_recorded', $user, $schedule->application, [], ['interview_id' => $schedule->id, 'attendance' => $request->validated('attendance')]);

        return response()->json(['data' => $this->present($schedule, $request)]);
    }

    private function present(InterviewSchedule $schedule, Request $request): array
    {
        return InterviewResource::make($schedule->load(self::WITH))->resolve($request);
    }
}