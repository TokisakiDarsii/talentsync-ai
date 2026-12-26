<?php

namespace App\Support;

final class ProtectedTerms
{
    // Words that must never appear in an interview question the system writes.
    public const FOR_QUESTIONS = '/\b(age|aged|old|young|elderly|gender|male|female|man|woman|married|marital|single|divorced|pregnan\w*|children|kids|family|religio\w*|church|mosque|muslim|christian|race|racial|ethnic\w*|nationality|citizen\w*|born|disabilit\w*|disabled|health|illness|political|politics|sexual\w*|lgbt\w*)\b/i';

    // Personal traits that must not appear in a summary of an answer unless the applicant wrote them.
    public const TRAITS = '/\b(age|aged|elderly|young|gender|male|female|pregnan\w*|married|marital|religio\w*|muslim|christian|catholic|jewish|hindu|race|racial|ethnic\w*|nationality|citizen\w*|disabilit\w*|disabled|sexual\w*|lgbt\w*)\b/i';

    public static function inQuestion(string $text): bool
    {
        return preg_match(self::FOR_QUESTIONS, $text) === 1;
    }

    /** True if the summary mentions a personal trait that the source text does not. */
    public static function invented(string $summary, string $source): bool
    {
        preg_match_all(self::TRAITS, $summary, $found);

        foreach ($found[0] as $word) {
            if (stripos($source, $word) === false) {
                return true;
            }
        }

        return false;
    }
}