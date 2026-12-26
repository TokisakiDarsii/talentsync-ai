<?php

namespace App\Console\Commands;

use App\Enums\ParseStatus;
use App\Models\ResumeExtraction;
use Illuminate\Console\Command;

class RecoverStaleResumes extends Command
{
    protected $signature = 'resumes:recover-stale {--minutes=15 : How long an extraction may stay unfinished}';

    protected $description = 'Marks resume extractions that never finished as failed, so the applicant can retry them.';

    public function handle(): int
    {
        $cutoff = now()->subMinutes(max(1, (int) $this->option('minutes')));

        $count = ResumeExtraction::query()
            ->whereIn('status', [ParseStatus::Pending->value, ParseStatus::Processing->value])
            ->where('updated_at', '<', $cutoff)
            ->update(['status' => ParseStatus::Failed->value, 'error' => 'Processing took too long or was interrupted. Try again.']);

        $this->info("Marked {$count} unfinished extraction(s) as failed.");

        return self::SUCCESS;
    }
}