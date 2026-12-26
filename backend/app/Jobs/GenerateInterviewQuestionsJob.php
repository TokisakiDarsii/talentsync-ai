<?php

namespace App\Jobs;

use App\Enums\InterviewSessionStatus;
use App\Events\AiInterviewReady;
use App\Models\InterviewSession;
use App\Services\Interviews\InterviewQuestionGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class GenerateInterviewQuestionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $sessionId)
    {
    }

    public function handle(InterviewQuestionGenerator $generator): void
    {
        $session = InterviewSession::query()->with('application.jobPosting.skills')->find($this->sessionId);

        // Deleted or already handled while it was waiting in the queue.
        if ($session === null || $session->status !== InterviewSessionStatus::Generating) {
            return;
        }

        try {
            $result = $generator->generate($session->application->jobPosting, (int) $session->technical_count, (int) $session->behavioral_count);

            DB::transaction(function () use ($session, $result) {
                foreach ($result['questions'] as $index => $question) {
                    $session->questions()->create($question + ['position' => $index + 1]);
                }
                $session->forceFill(['status' => InterviewSessionStatus::Ready, 'generation_error' => null])->save();
            });
        } catch (Throwable $e) {
            report($e);
            $session->forceFill(['status' => InterviewSessionStatus::GenerationFailed, 'generation_error' => 'The questions could not be generated.'])->save();

            return;
        }

        event(new AiInterviewReady($session));
    }

    // Called when the worker crashed or the job ran out of time.
    public function failed(?Throwable $exception): void
    {
        InterviewSession::query()
            ->whereKey($this->sessionId)
            ->where('status', InterviewSessionStatus::Generating->value)
            ->update(['status' => InterviewSessionStatus::GenerationFailed->value, 'generation_error' => 'The questions could not be generated.']);
    }
}