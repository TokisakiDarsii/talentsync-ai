<?php

namespace App\Events;

use App\Models\InterviewSchedule;
use Illuminate\Foundation\Events\Dispatchable;

class InterviewRescheduled
{
    use Dispatchable;

    public function __construct(public readonly InterviewSchedule $schedule, public readonly string $previousStart)
    {
    }
}
