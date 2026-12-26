<?php

namespace App\Http\Controllers\Api;

use App\Enums\EvaluationStatus;
use App\Enums\InterviewSessionStatus;
use App\Enums\QuestionKind;
use App\Events\AiInterviewAbandoned;
use App\Events\AiInterviewSubmitted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Interviews\AnswerRequest;
use App\Http\Requests\Interviews\GenerateInterviewRequest;
use App\Http\Requests\Interviews\ReviewInterviewRequest;
use App\Http\Resources\InterviewSessionResource;
use App\Jobs\EvaluateInterviewJob;
use App\Jobs\GenerateInterviewQuestionsJob;
use App\Models\Application;
use App\Models\InterviewAnswer;
use App\Models\InterviewQuestion;
use App\Models\InterviewSession;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Interviews\InterviewSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class InterviewSessionController extends Controller
{
    private const WITH = ['application.applicantProfile.user', 'application.jobPosting', 'questions.answer', 'evaluation', 'reviewer'];

    // A background task that has not finished after this long is considered stuck and may be started again.
    private const STALE_MINUTES = 15;

    public function index(Request $request): JsonResponse
    {
        $query = InterviewSession::query()->with(self::WITH)->visibleTo($request->user())->orderByDesc('id');

        if ($request->filled('application_id')) {
            $query->where('application_id', (int) $request->query('application_id'));
        }

        return response()->json(['data' => InterviewSessionResource::collection($query->limit(50)->get())->resolve($request)]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->find($request->user(), $id), $request)]);
    }

    // ---- recruiter ----

    public function generate(GenerateInterviewRequest $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $application = Application::query()->with('jobPosting')->visibleTo($user)->find((int) $request->validated('application_id'));

        if ($application === null) {
            throw ValidationException::withMessages(['application_id' => ['Application not found.']]);
        }
        Gate::authorize('analyse', $application);

        if ($application->status->isTerminal()) {
            throw ValidationException::withMessages(['application_id' => ['AI interviews are only available for active applications.']]);
        }
        abort_if(InterviewSession::query()->where('application_id', $application->id)->exists(), 409, 'An AI interview already exists for this application.');

        try {
            $session = new InterviewSession();
            $session->forceFill([
                'application_id' => $application->id,
                'created_by' => $user->id,
                'status' => InterviewSessionStatus::Generating,
                'evaluation_status' => EvaluationStatus::None,
                'technical_count' => (int) $request->validated('technical_count'),
                'behavioral_count' => (int) $request->validated('behavioral_count'),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            abort(409, 'An AI interview already exists for this application.');
        }

        $this->queue(fn () => GenerateInterviewQuestionsJob::dispatch($session->id), function () use ($session) {
            $session->forceFill(['status' => InterviewSessionStatus::GenerationFailed, 'generation_error' => 'The questions could not be generated.'])->save();
        });

        $audit->record('ai_interview.generated', $user, $application, [], ['session_id' => $session->id]);

        return response()->json(['data' => $this->present($this->find($user, $session->id), $request)], 202);
    }

    public function evaluate(Request $request, AuditLogger $audit): JsonResponse
    {
        $request->validate(['session_id' => ['required', 'integer']]);
        $user = $request->user();
        $session = $this->find($user, (int) $request->input('session_id'));

        abort_unless($session->status === InterviewSessionStatus::Submitted, 409, 'Only submitted interviews can be evaluated.');

        $running = in_array($session->evaluation_status, [EvaluationStatus::Pending, EvaluationStatus::Processing], true)
            && $session->updated_at->gt(now()->subMinutes(self::STALE_MINUTES));
        abort_if($running, 409, 'The evaluation is already running.');
        abort_if($session->evaluation_status === EvaluationStatus::Completed, 409, 'This interview has already been evaluated.');

        $session->forceFill(['evaluation_status' => EvaluationStatus::Pending])->save();
        $this->queue(fn () => EvaluateInterviewJob::dispatch($session->id), function () use ($session) {
            $session->forceFill(['evaluation_status' => EvaluationStatus::Failed])->save();
        });

        $audit->record('ai_interview.evaluation_requested', $user, $session->application, [], ['session_id' => $session->id]);

        return response()->json(['data' => $this->present($this->find($user, $session->id), $request)], 202);
    }

    public function destroy(Request $request, AuditLogger $audit, int $id): Response
    {
        $user = $request->user();
        $session = $this->find($user, $id);

        abort_unless(
            in_array($session->status, [InterviewSessionStatus::Ready, InterviewSessionStatus::GenerationFailed], true),
            409,
            'Only interviews that have not started can be discarded.',
        );

        $application = $session->application;
        $session->delete();
        $audit->record('ai_interview.discarded', $user, $application, [], ['session_id' => $id]);

        return response()->noContent();
    }

    public function review(ReviewInterviewRequest $request, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $session = $this->find($user, $id);

        abort_unless(
            in_array($session->status, [InterviewSessionStatus::Submitted, InterviewSessionStatus::Abandoned], true),
            409,
            'Only finished interviews can be reviewed.',
        );

        $session->forceFill([
            'recruiter_comment' => $request->validated('comment') ?: null,
            'reviewed_at' => now(),
            'reviewed_by' => $user->id,
        ])->save();

        // The comment is the recruiter's own assessment and is not copied into the audit log.
        $audit->record('ai_interview.reviewed', $user, $session->application, [], ['session_id' => $session->id]);

        return response()->json(['data' => $this->present($this->find($user, $id), $request)]);
    }

    // ---- applicant: one go, no way back ----

    public function start(Request $request, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $this->find($user, $id);

        $session = DB::transaction(function () use ($id) {
            $locked = InterviewSession::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            abort_unless($locked->status === InterviewSessionStatus::Ready, 409, $locked->status === InterviewSessionStatus::InProgress
                ? 'This interview has already been started and cannot be resumed.'
                : 'This interview is not available to start.');

            $locked->forceFill(['status' => InterviewSessionStatus::InProgress, 'started_at' => now()])->save();

            return $locked;
        });

        $audit->record('ai_interview.started', $user, $session->application, [], ['session_id' => $session->id]);

        return response()->json([
            'data' => $this->present($this->find($user, $id), $request),
            'question' => $this->question($this->currentQuestion($session)),
        ]);
    }

    public function answer(AnswerRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->find($user, $id);
        $text = (string) $request->validated('answer');

        [$next, $answered] = DB::transaction(function () use ($id, $request, $text) {
            $session = InterviewSession::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($session->status === InterviewSessionStatus::InProgress, 409, 'This interview is not in progress.');

            $current = $this->currentQuestion($session);
            abort_if($current === null || $current->id !== (int) $request->validated('question_id'), 409, 'That is not the current question.');

            $answer = new InterviewAnswer(['answer' => $text, 'answered_at' => now()]);
            $answer->forceFill(['interview_question_id' => $current->id])->save();

            $this->maybeAddFollowUp($session, $current, $text);

            $answered = InterviewAnswer::query()->whereHas('question', fn ($q) => $q->where('interview_session_id', $session->id))->count();

            return [$this->currentQuestion($session), $answered];
        });

        return response()->json(['data' => ['done' => $next === null, 'question' => $this->question($next), 'answered_count' => $answered]]);
    }

    public function submit(Request $request, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $this->find($user, $id);

        $session = DB::transaction(function () use ($id) {
            $locked = InterviewSession::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            abort_unless($locked->status === InterviewSessionStatus::InProgress, 409, 'This interview is not in progress.');
            abort_if($this->currentQuestion($locked) !== null, 409, 'Answer every question before submitting.');

            $locked->forceFill([
                'status' => InterviewSessionStatus::Submitted,
                'submitted_at' => now(),
                'evaluation_status' => EvaluationStatus::Pending,
            ])->save();

            return $locked;
        });

        $this->queue(fn () => EvaluateInterviewJob::dispatch($session->id), function () use ($session) {
            $session->forceFill(['evaluation_status' => EvaluationStatus::Failed])->save();
        });

        $audit->record('ai_interview.submitted', $user, $session->application, [], ['session_id' => $session->id]);
        event(new AiInterviewSubmitted($session));

        return response()->json(['data' => $this->present($this->find($user, $id), $request)]);
    }

    // Safe to call again: it only ever changes an interview that is in progress.
    public function abandon(Request $request, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $this->find($user, $id);

        $changed = DB::transaction(function () use ($id) {
            $locked = InterviewSession::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== InterviewSessionStatus::InProgress) {
                return null;
            }
            $locked->forceFill(['status' => InterviewSessionStatus::Abandoned])->save();

            return $locked;
        });

        if ($changed !== null) {
            $audit->record('ai_interview.abandoned', $user, $changed->application, [], ['session_id' => $changed->id]);
            event(new AiInterviewAbandoned($changed));
        }

        return response()->json(['data' => $this->present($this->find($user, $id), $request)]);
    }

    // ---- helpers ----

    // Sessions this person cannot see are reported as missing (404), never as forbidden.
    private function find(User $user, int $id): InterviewSession
    {
        return InterviewSession::query()->with(self::WITH)->visibleTo($user)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function present(InterviewSession $session, Request $request): array
    {
        return InterviewSessionResource::make($session)->resolve($request);
    }

    private function currentQuestion(InterviewSession $session): ?InterviewQuestion
    {
        return InterviewQuestion::query()
            ->where('interview_session_id', $session->id)
            ->whereDoesntHave('answer')
            ->orderBy('position')
            ->first();
    }

    /** @return array<string, mixed>|null */
    private function question(?InterviewQuestion $question): ?array
    {
        return $question === null ? null : [
            'id' => $question->id,
            'kind' => $question->kind->value,
            'competency' => $question->competency,
            'text' => $question->text,
            'parent_id' => $question->parent_question_id,
        ];
    }

    // A short answer earns a follow-up, written by rule so the applicant is never kept waiting for the AI.
    private function maybeAddFollowUp(InterviewSession $session, InterviewQuestion $question, string $answer): void
    {
        if ($question->kind === QuestionKind::FollowUp) {
            return;
        }

        $words = count(preg_split('/\s+/u', trim($answer), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if ($words >= InterviewSettings::SHORT_ANSWER_WORDS) {
            return;
        }

        $used = InterviewQuestion::query()->where('interview_session_id', $session->id)->where('kind', QuestionKind::FollowUp->value)->count();
        if ($used >= InterviewSettings::maxFollowUps()) {
            return;
        }

        // Make room right after the question: move the later ones up in two steps so the unique position never clashes.
        $after = InterviewQuestion::query()->where('interview_session_id', $session->id)->where('position', '>', $question->position);
        (clone $after)->increment('position', 1000);
        InterviewQuestion::query()->where('interview_session_id', $session->id)->where('position', '>', 1000)->decrement('position', 999);

        $session->questions()->create([
            'position' => $question->position + 1,
            'kind' => QuestionKind::FollowUp->value,
            'competency' => $question->competency,
            'parent_question_id' => $question->id,
            'text' => $question->kind === QuestionKind::Technical
                ? "Can you walk through a specific example of {$question->competency} in practice, including what you did and the result?"
                : 'Can you share a specific example, including what you did and what the result was?',
        ]);
    }

    // If the queue itself is down, say so instead of leaving the task waiting forever.
    private function queue(callable $dispatch, callable $onFailure): void
    {
        try {
            $dispatch();
        } catch (Throwable $e) {
            report($e);
            $onFailure();
        }
    }
}