<?php

namespace App\Events;

use App\Models\InterviewSchedule;
use Illuminate\Foundation\Events\Dispatchable;

class InterviewCancelled
{
    use Dispatchable;

    public function __construct(public readonly InterviewSchedule $schedule)
    {
    }
}
