<?php

namespace App\Jobs;

use App\Enums\EvaluationStatus;
use App\Enums\InterviewSessionStatus;
use App\Models\InterviewSession;
use App\Services\Ai\AiInvalidResponseException;
use App\Services\Ai\AiUnavailableException;
use App\Services\Interviews\InterviewEvaluator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class EvaluateInterviewJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $sessionId)
    {
    }

    public function handle(InterviewEvaluator $evaluator): void
    {
        $session = InterviewSession::query()->with(['application.jobPosting', 'questions.answer', 'questions.parent'])->find($this->sessionId);

        if ($session === null || $session->status !== InterviewSessionStatus::Submitted) {
            return;
        }

        $session->forceFill(['evaluation_status' => EvaluationStatus::Processing])->save();

        try {
            $session->evaluation()->updateOrCreate([], $evaluator->evaluate($session));
            $session->forceFill(['evaluation_status' => EvaluationStatus::Completed])->save();
        } catch (AiUnavailableException|AiInvalidResponseException $e) {
            // Expected when the AI is off. The answers stay readable and the evaluation can be run again.
            logger()->notice('An interview evaluation could not be completed.', ['session' => $session->id, 'reason' => $e->getMessage()]);
            $session->forceFill(['evaluation_status' => EvaluationStatus::Failed])->save();
        } catch (Throwable $e) {
            report($e);
            $session->forceFill(['evaluation_status' => EvaluationStatus::Failed])->save();
        }
    }

    // Called when the worker crashed or the job ran out of time.
    public function failed(?Throwable $exception): void
    {
        InterviewSession::query()
            ->whereKey($this->sessionId)
            ->whereIn('evaluation_status', [EvaluationStatus::Pending->value, EvaluationStatus::Processing->value])
            ->update(['evaluation_status' => EvaluationStatus::Failed->value]);
    }
}