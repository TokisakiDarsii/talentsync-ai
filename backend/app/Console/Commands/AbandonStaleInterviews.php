<?php

namespace App\Console\Commands;

use App\Enums\InterviewSessionStatus;
use App\Events\AiInterviewAbandoned;
use App\Models\InterviewSession;
use App\Services\Interviews\InterviewSettings;
use Illuminate\Console\Command;

class AbandonStaleInterviews extends Command
{
    protected $signature = 'interviews:abandon-stale';

    protected $description = 'Ends AI interviews that were started but never finished (the applicant left without submitting).';

    public function handle(): int
    {
        $cutoff = now()->subMinutes(InterviewSettings::sessionTimeoutMinutes());
        $count = 0;

        InterviewSession::query()
            ->where('status', InterviewSessionStatus::InProgress->value)
            ->where('started_at', '<', $cutoff)
            ->each(function (InterviewSession $session) use (&$count) {
                $session->forceFill(['status' => InterviewSessionStatus::Abandoned])->save();
                event(new AiInterviewAbandoned($session));
                $count++;
            });

        $this->info("Ended {$count} unfinished interview(s).");

        return self::SUCCESS;
    }
}