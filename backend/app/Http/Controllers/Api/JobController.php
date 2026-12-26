<?php

namespace App\Http\Controllers\Api;

use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\SkillType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\JobRequest;
use App\Http\Resources\JobResource;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class JobController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $perPage = min(50, max(1, (int) $request->query('per_page', 8)));

        $query = $this->baseQuery($user)->visibleTo($user)->orderByDesc('id');

        $search = $request->query('search');
        if (is_string($search) && trim($search) !== '') {
            $query->search($search);
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', (int) $request->query('category_id'));
        }
        $location = $request->query('location');
        if (is_string($location) && trim($location) !== '') {
            $query->where('location', 'like', '%'.Like::escape(mb_substr(trim($location), 0, 100)).'%');
        }
        $this->enumFilter($query, 'employment_type', $request->query('employment_type'), EmploymentType::class);
        if (! $user->isApplicant()) {
            $this->enumFilter($query, 'status', $request->query('status'), JobStatus::class);
        }

        return JobResource::collection($query->paginate($perPage));
    }

    public function show(Request $request, int $id): JobResource
    {
        $user = $request->user();
        $job = $this->find($user, $id);
        Gate::authorize('view', $job);

        return new JobResource($job);
    }

    public function store(JobRequest $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('create', JobPosting::class);

        $job = DB::transaction(function () use ($request, $user) {
            $job = new JobPosting($request->jobAttributes());
            // The owner and the status are never taken from the request.
            $job->forceFill(['recruiter_id' => $user->id, 'status' => JobStatus::Draft, 'published_at' => null])->save();
            $this->syncSkills($job, $request->validated('required_skills'), $request->validated('preferred_skills') ?? []);

            return $job;
        });

        $audit->record('job.created', $user, $job, [], ['title' => $job->title]);

        return (new JobResource($this->find($user, $job->id)))->response()->setStatusCode(201);
    }

    public function update(JobRequest $request, AuditLogger $audit, int $id): JobResource
    {
        $user = $request->user();
        $job = $this->find($user, $id);
        Gate::authorize('update', $job);

        DB::transaction(function () use ($request, $job) {
            $job->fill($request->jobAttributes())->save();
            $this->syncSkills($job, $request->validated('required_skills'), $request->validated('preferred_skills') ?? []);
        });

        $audit->record('job.updated', $user, $job, [], ['fields' => array_keys($job->getChanges())]);

        return new JobResource($this->find($user, $job->id));
    }

    public function publish(Request $request, AuditLogger $audit, int $id): JobResource
    {
        $user = $request->user();
        $job = $this->find($user, $id);
        Gate::authorize('publish', $job);

        $request->validate(['published' => ['required', 'boolean']]);
        $publish = $request->boolean('published');

        if ($publish && $job->deadline->lt(today())) {
            throw ValidationException::withMessages(['deadline' => ['Update the deadline before publishing.']]);
        }

        $job->forceFill($publish
            ? ['status' => JobStatus::Published, 'published_at' => $job->published_at ?? now()]
            : ['status' => JobStatus::Draft])->save();

        $audit->record($publish ? 'job.published' : 'job.unpublished', $user, $job);

        return new JobResource($this->find($user, $job->id));
    }

    public function destroy(Request $request, AuditLogger $audit, int $id): Response
    {
        $user = $request->user();
        $job = $this->find($user, $id);
        Gate::authorize('delete', $job);

        $job->delete();
        $audit->record('job.deleted', $user, $job, ['title' => $job->title]);

        return response()->noContent();
    }

    private function baseQuery(User $user): Builder
    {
        $query = JobPosting::query()
            ->with(['category', 'skills' => fn ($q) => $q->orderBy('id')]);

        if ($user->isApplicant()) {
            $query->withExists(['applications as has_applied' => fn ($a) => $a->whereHas(
                'applicantProfile',
                fn ($p) => $p->where('user_id', $user->id),
            )]);
        } else {
            $query->withCount('applications');
        }

        return $query;
    }

    // Jobs this person cannot see are reported as missing (404), never as forbidden.
    private function find(User $user, int $id): JobPosting
    {
        return $this->baseQuery($user)->visibleTo($user)->findOrFail($id);
    }

    /** @param  class-string<\BackedEnum>  $enum */
    private function enumFilter(Builder $query, string $column, mixed $value, string $enum): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $case = is_string($value) ? $enum::tryFrom($value) : null;

        if ($case === null) {
            $query->whereRaw('1 = 0');
        } else {
            $query->where($column, $case->value);
        }
    }

    /**
     * @param  list<string>  $required
     * @param  list<string>  $preferred
     */
    private function syncSkills(JobPosting $job, array $required, array $preferred): void
    {
        $job->skills()->delete();

        foreach ($required as $name) {
            $job->skills()->create(['name' => $name, 'type' => SkillType::Required->value]);
        }
        foreach ($preferred as $name) {
            $job->skills()->create(['name' => $name, 'type' => SkillType::Preferred->value]);
        }
    }
}