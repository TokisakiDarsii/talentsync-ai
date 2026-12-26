<?php

namespace App\Support;

use Throwable;

/** Turns a mail exception into a short message that is safe to store and show. Server details stay in the log. */
final class EmailError
{
    public static function describe(Throwable $e): string
    {
        $message = strtolower($e->getMessage());

        return match (true) {
            str_contains($message, 'connection could not be established'),
            str_contains($message, 'connection refused'),
            str_contains($message, 'failed to connect'),
            str_contains($message, 'timed out') => 'Could not connect to the mail server.',
            str_contains($message, 'authenticat') => 'The mail server rejected the login.',
            default => 'The message could not be sent.',
        };
    }
}