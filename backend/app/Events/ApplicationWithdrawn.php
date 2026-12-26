<?php

namespace App\Events;

use App\Models\Application;
use Illuminate\Foundation\Events\Dispatchable;

class ApplicationWithdrawn
{
    use Dispatchable;

    public function __construct(public readonly Application $application)
    {
    }
}