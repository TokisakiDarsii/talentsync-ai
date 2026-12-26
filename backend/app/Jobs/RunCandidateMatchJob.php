<?php

namespace App\Jobs;

use App\Enums\TaskStatus;
use App\Models\CandidateMatchScore;
use App\Services\Matching\MatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class RunCandidateMatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $applicationId)
    {
    }

    public function handle(MatchService $service): void
    {
        $service->run($this->applicationId);
    }

    // Called when the worker crashed or the job ran out of time.
    public function failed(?Throwable $exception): void
    {
        CandidateMatchScore::query()
            ->where('application_id', $this->applicationId)
            ->whereIn('status', [TaskStatus::Pending->value, TaskStatus::Processing->value])
            ->update(['status' => TaskStatus::Failed->value, 'error' => 'The analysis took too long or was interrupted. Try again.']);
    }
}