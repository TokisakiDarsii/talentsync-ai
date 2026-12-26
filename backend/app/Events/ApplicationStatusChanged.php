<?php

namespace App\Events;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class ApplicationStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Application $application,
        public readonly ApplicationStatus $from,
        public readonly ApplicationStatus $to,
        public readonly ?User $actor,
        public readonly ?string $remarks,
        // True when booking an interview moved the application on, rather than a recruiter choosing the new status.
        public readonly bool $viaInterview = false,
    ) {
    }
}