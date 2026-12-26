<?php

namespace App\Events;

use App\Models\InterviewSession;
use Illuminate\Foundation\Events\Dispatchable;

class AiInterviewReady
{
    use Dispatchable;

    public function __construct(public readonly InterviewSession $session)
    {
    }
}
