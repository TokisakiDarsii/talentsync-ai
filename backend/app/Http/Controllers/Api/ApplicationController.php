<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Enums\ParseStatus;
use App\Events\ApplicationStatusChanged;
use App\Events\ApplicationSubmitted;
use App\Events\ApplicationWithdrawn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\StoreApplicationRequest;
use App\Http\Requests\Applications\UpdateApplicationStatusRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\JobPosting;
use App\Models\Resume;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApplicationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->query('per_page', 8)));

        $query = $this->baseQuery()->visibleTo($user)->orderByDesc('id');

        $status = $request->query('status');
        if ($status !== null && $status !== '') {
            $case = is_string($status) ? ApplicationStatus::tryFrom($status) : null;
            if ($case === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('status', $case->value);
            }
        }

        if ($request->filled('job_id')) {
            $query->where('job_posting_id', (int) $request->query('job_id'));
        }

        $search = $request->query('search');
        if (is_string($search) && trim($search) !== '') {
            $like = '%'.Like::escape(mb_substr(trim($search), 0, 100)).'%';
            $query->where(function (Builder $q) use ($like, $user) {
                $q->whereHas('jobPosting', fn (Builder $j) => $j->where('title', 'like', $like));
                if ($user->isRecruiter()) {
                    $q->orWhereHas('applicantProfile.user', fn (Builder $u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like));
                }
            });
        }

        return ApplicationResource::collection($query->paginate($perPage));
    }

    public function show(Request $request, int $id): ApplicationResource
    {
        $user = $request->user();
        $application = $this->find($user, $id);
        Gate::authorize('view', $application);

        return new ApplicationResource($this->withDetail($application, $user), true);
    }

    public function store(StoreApplicationRequest $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('create', Application::class);

        $job = JobPosting::query()->open()->find($request->validated('job_id'));
        abort_if($job === null, 422, 'This job is not accepting applications.');

        $profile = $user->applicantProfile ?? $user->applicantProfile()->create([]);

        $resume = Resume::query()
            ->where('applicant_profile_id', $profile->id)
            ->whereHas('extraction', fn (Builder $q) => $q->where('status', ParseStatus::Parsed->value))
            ->with('extraction')
            ->find($request->validated('resume_id'));
        if ($resume === null) {
            throw ValidationException::withMessages(['resume_id' => ['Choose one of your parsed resumes.']]);
        }

        // One application per person per job, withdrawn ones included.
        $already = Application::withTrashed()
            ->where('job_posting_id', $job->id)
            ->where('applicant_profile_id', $profile->id)
            ->exists();
        abort_if($already, 409, 'You have already applied for this job.');

        $letter = $request->validated('cover_letter');

        try {
            $application = DB::transaction(function () use ($job, $profile, $resume, $letter, $user) {
                $application = new Application(['cover_letter' => filled($letter) ? $letter : null]);
                $application->forceFill([
                    'job_posting_id' => $job->id,
                    'applicant_profile_id' => $profile->id,
                    'resume_id' => $resume->id,
                    'status' => ApplicationStatus::Submitted,
                    'status_changed_at' => now(),
                    // A copy of the resume details as they are now, so later edits do not change what the recruiter evaluates.
                    'extraction_snapshot' => array_merge($resume->extraction->structured ?? [], [
                        'verified' => $resume->extraction->verified_at !== null,
                        'confidence' => $resume->extraction->confidence,
                    ]),
                ])->save();

                $application->statusHistories()->create([
                    'from_status' => null,
                    'to_status' => ApplicationStatus::Submitted,
                    'changed_by' => $user->id,
                ]);

                return $application;
            });
        } catch (UniqueConstraintViolationException) {
            // Two requests at the same moment: the unique index decides.
            abort(409, 'You have already applied for this job.');
        }

        $audit->record('application.submitted', $user, $application, [], ['job_id' => $job->id]);
        event(new ApplicationSubmitted($application));

        return (new ApplicationResource($this->find($user, $application->id)))->response()->setStatusCode(201);
    }

    public function updateStatus(UpdateApplicationStatusRequest $request, AuditLogger $audit, int $id): ApplicationResource
    {
        $user = $request->user();
        $application = $this->find($user, $id);
        Gate::authorize('updateStatus', $application);

        $to = ApplicationStatus::from($request->validated('status'));
        $remarks = filled($request->validated('remarks')) ? $request->validated('remarks') : null;

        // The row is locked so two recruiters cannot move the same application at once.
        $from = DB::transaction(function () use ($application, $to, $remarks, $user) {
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canMoveTo($to)) {
                throw ValidationException::withMessages(['status' => ['That status change is not allowed from the current status.']]);
            }

            $from = $locked->status;
            $locked->forceFill(['status' => $to, 'status_changed_at' => now()])->save();
            $locked->statusHistories()->create([
                'from_status' => $from,
                'to_status' => $to,
                'changed_by' => $user->id,
                'remarks' => $remarks,
            ]);

            return $from;
        });

        $application->refresh();
        $audit->record('application.status_changed', $user, $application, ['status' => $from->value], ['status' => $to->value]);
        event(new ApplicationStatusChanged($application, $from, $to, $user, $remarks));

        return new ApplicationResource($this->withDetail($this->find($user, $id), $user), true);
    }

    public function withdraw(Request $request, AuditLogger $audit, int $id): ApplicationResource
    {
        $user = $request->user();
        $application = $this->find($user, $id);
        Gate::authorize('withdraw', $application);

        $from = DB::transaction(function () use ($application, $user) {
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status->canBeWithdrawn(), 409, 'This application can no longer be withdrawn.');

            $from = $locked->status;
            $locked->forceFill(['status' => ApplicationStatus::Withdrawn, 'status_changed_at' => now()])->save();
            $locked->statusHistories()->create([
                'from_status' => $from,
                'to_status' => ApplicationStatus::Withdrawn,
                'changed_by' => $user->id,
            ]);

            return $from;
        });

        $application->refresh();
        $audit->record('application.withdrawn', $user, $application, ['status' => $from->value], ['status' => ApplicationStatus::Withdrawn->value]);
        event(new ApplicationWithdrawn($application));

        return new ApplicationResource($this->withDetail($this->find($user, $id), $user), true);
    }

    private function baseQuery(): Builder
    {
        return Application::query()->with(['jobPosting', 'resume', 'applicantProfile.user']);
    }

    // Applications this person cannot see are reported as missing (404), never as forbidden.
    private function find(User $user, int $id): Application
    {
        return $this->baseQuery()->visibleTo($user)->findOrFail($id);
    }

    private function withDetail(Application $application, User $user): Application
    {
        return $application->load(['statusHistories.changedBy', ...($user->isRecruiter() ? ['notes.author'] : [])]);
    }
}