<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Extractions that never finished (for example the queue worker was stopped) are marked failed so the applicant can retry.
\Illuminate\Support\Facades\Schedule::command('resumes:recover-stale')->everyFiveMinutes();

// An AI interview that was started but never submitted is ended after the timeout (2 hours by default).
\Illuminate\Support\Facades\Schedule::command('interviews:abandon-stale')->everyFiveMinutes();

// Interview reminders, 24 hours and 1 hour before. Needs the scheduler (php artisan schedule:work in development).
\Illuminate\Support\Facades\Schedule::command('interviews:send-reminders')->everyFiveMinutes();


// Emails that could not be sent are tried again, for up to 48 hours.
\Illuminate\Support\Facades\Schedule::command('emails:retry-failed')->hourly();

