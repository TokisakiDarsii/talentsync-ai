<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Matching\OverrideMatchRequest;
use App\Http\Requests\Matching\RunMatchRequest;
use App\Http\Resources\MatchResource;
use App\Jobs\RunCandidateMatchJob;
use App\Models\Application;
use App\Models\CandidateMatchScore;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Matching\MatchService;
use App\Services\Matching\MatchSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

// Decision support for recruiters. Nothing here changes an application's status or rejects anybody.
class MatchController extends Controller
{
    // A run that has not finished after this long is considered stuck and may be started again.
    private const STALE_MINUTES = 15;

    public function show(Request $request, int $id): JsonResponse
    {
        $application = $this->ownedApplication($request->user(), $id);
        $match = CandidateMatchScore::query()->with('overriddenBy')->where('application_id', $application->id)->first();

        return response()->json(['data' => $match ? MatchResource::make($match)->resolve($request) : null]);
    }

    public function run(RunMatchRequest $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();

        if ($request->filled('job_id')) {
            return $this->runForJob($user, (int) $request->input('job_id'), $audit);
        }

        $application = Application::query()->with('jobPosting')->visibleTo($user)->find((int) $request->input('application_id'));
        if ($application === null) {
            throw ValidationException::withMessages(['application_id' => ['Application not found.']]);
        }
        Gate::authorize('analyse', $application);

        $existing = CandidateMatchScore::query()->where('application_id', $application->id)->first();
        abort_if($existing !== null && $this->inFlight($existing), 409, 'The analysis is already running.');

        $row = $this->queue($application, $existing);
        $audit->record('match.run', $user, $application, [], ['scope' => 'application']);

        return MatchResource::make($row->refresh())->response()->setStatusCode(202);
    }

    public function override(OverrideMatchRequest $request, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $application = $this->ownedApplication($user, $id);
        $match = CandidateMatchScore::query()->where('application_id', $application->id)->first();

        abort_if($match === null || $match->status !== TaskStatus::Completed, 409, 'Run the AI analysis before adding your own assessment.');

        $match->forceFill([
            'override_level' => $request->validated('level'),
            'override_reason' => $request->validated('reason'),
            'overridden_by' => $user->id,
            'overridden_at' => now(),
        ])->save();

        $audit->record('match.override_set', $user, $application, [], ['level' => $request->validated('level'), 'reason' => $request->validated('reason')]);

        return response()->json(['data' => MatchResource::make($match->refresh())->resolve($request)]);
    }

    public function clearOverride(Request $request, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $application = $this->ownedApplication($user, $id);
        $match = CandidateMatchScore::query()->where('application_id', $application->id)->firstOrFail();

        $match->forceFill(['override_level' => null, 'override_reason' => null, 'overridden_by' => null, 'overridden_at' => null])->save();
        $audit->record('match.override_cleared', $user, $application);

        return response()->json(['data' => MatchResource::make($match->refresh())->resolve($request)]);
    }

    public function ranking(Request $request, int $id): JsonResponse
    {
        $job = JobPosting::query()->where('recruiter_id', $request->user()->id)->findOrFail($id);

        $rows = $job->applications()
            ->with(['applicantProfile.user', 'matchScore'])
            ->orderBy('id')
            ->limit(500)
            ->get()
            ->map(function (Application $application) {
                $match = $application->matchScore;
                $user = $application->applicantProfile->user;

                return [
                    'application_id' => $application->id,
                    'applicant' => ['name' => $user->name, 'email' => $user->email],
                    'status' => $application->status->value,
                    'match' => $match === null ? null : [
                        'status' => $match->status->value,
                        'overall' => $match->overall,
                        'level' => $match->level?->value,
                        'matching_skills_count' => count($match->matching_skills ?? []),
                        'missing_skills_count' => count($match->missing_skills ?? []),
                        'override_level' => $match->override_level?->value,
                    ],
                ];
            })
            ->sort(function (array $a, array $b) {
                $scoreA = ($a['match']['status'] ?? null) === 'completed' ? ($a['match']['overall'] ?? -1) : -2;
                $scoreB = ($b['match']['status'] ?? null) === 'completed' ? ($b['match']['overall'] ?? -1) : -2;

                return [$scoreB, $a['application_id']] <=> [$scoreA, $b['application_id']];
            })
            ->values()
            ->all();

        return response()->json(['data' => [
            'job' => ['id' => $job->id, 'title' => $job->title],
            'weights' => MatchSettings::weights(),
            'rows' => $rows,
        ]]);
    }

    private function runForJob(User $user, int $jobId, AuditLogger $audit): JsonResponse
    {
        $job = JobPosting::query()->where('recruiter_id', $user->id)->find($jobId);
        if ($job === null) {
            throw ValidationException::withMessages(['job_id' => ['Job not found.']]);
        }

        $queued = 0;
        $applications = $job->applications()
            ->with('matchScore')
            ->whereNotIn('status', [ApplicationStatus::Hired->value, ApplicationStatus::Rejected->value, ApplicationStatus::Withdrawn->value])
            ->orderBy('id')
            ->get();

        foreach ($applications as $application) {
            $existing = $application->matchScore;
            if ($existing !== null && ($existing->status === TaskStatus::Completed || $this->inFlight($existing))) {
                continue;
            }
            $this->queue($application, $existing);
            $queued++;
        }

        $audit->record('match.run', $user, $job, [], ['scope' => 'job', 'queued' => $queued]);

        return response()->json(['data' => ['queued' => $queued]], 202);
    }

    private function queue(Application $application, ?CandidateMatchScore $existing): CandidateMatchScore
    {
        $row = $existing ?? (new CandidateMatchScore())->forceFill(['application_id' => $application->id]);
        $row->forceFill(['status' => TaskStatus::Pending, 'error' => null])->save();

        // If the queue itself is down, say so on the row instead of leaving it waiting forever.
        try {
            RunCandidateMatchJob::dispatch($application->id);
        } catch (Throwable $e) {
            report($e);
            app(MatchService::class)->fail($row, 'The analysis could not be started. Try again in a moment.');
        }

        return $row;
    }

    private function inFlight(CandidateMatchScore $match): bool
    {
        return in_array($match->status, [TaskStatus::Pending, TaskStatus::Processing], true)
            && $match->updated_at->gt(now()->subMinutes(self::STALE_MINUTES));
    }

    // Applications this person cannot see are reported as missing (404), never as forbidden.
    private function ownedApplication(User $user, int $id): Application
    {
        $application = Application::query()->with('jobPosting')->visibleTo($user)->findOrFail($id);
        Gate::authorize('analyse', $application);

        return $application;
    }
}