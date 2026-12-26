<?php

namespace App\Jobs;

/** Kept as a tiny holder so the job and the command share one limit. */
final class RetryFailedEmails
{
    // Three rounds of four attempts.
    public const MAX_ATTEMPTS = 12;
}