<?php

namespace App\Jobs;

use App\Enums\ParseStatus;
use App\Models\Resume;
use App\Models\ResumeExtraction;
use App\Services\Resumes\ResumeParser;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ParseResumeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // A bad file is reported on the resume itself and is not retried: trying the same file again gives the same result.
    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(public readonly int $resumeId)
    {
    }

    public function handle(ResumeParser $parser): void
    {
        $resume = Resume::query()->with('extraction')->find($this->resumeId);

        // Deleted while it was waiting in the queue.
        if ($resume === null) {
            return;
        }

        $parser->parse($resume);
    }

    // Called when the worker crashed or the job ran out of time.
    public function failed(?Throwable $exception): void
    {
        ResumeExtraction::query()
            ->where('resume_id', $this->resumeId)
            ->whereIn('status', [ParseStatus::Pending->value, ParseStatus::Processing->value])
            ->update(['status' => ParseStatus::Failed->value, 'error' => 'Processing took too long or was interrupted. Try again.']);
    }
}