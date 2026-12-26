<?php

namespace App\Support;

/** Removes contact details from free text before it is sent to the AI. */
final class Redactor
{
    public static function text(string $text): string
    {
        $text = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/', '[email removed]', $text) ?? $text;
        $text = preg_replace('~(?:https?://|www\.)\S+~i', '[link removed]', $text) ?? $text;

        // Long digit sequences look like phone numbers. Short ones (years, ranges such as "2019 - 2021") stay.
        return preg_replace_callback(
            '/(?<!\d)\+?\d[\d ().\-]{7,18}\d(?!\d)/',
            fn (array $m) => strlen((string) preg_replace('/\D/', '', $m[0])) >= 9 ? '[number removed]' : $m[0],
            $text,
        ) ?? $text;
    }
}