<?php

namespace App\Events;

use App\Models\InterviewSession;
use Illuminate\Foundation\Events\Dispatchable;

class AiInterviewSubmitted
{
    use Dispatchable;

    public function __construct(public readonly InterviewSession $session)
    {
    }
}
