<?php

namespace App\Services\Interviews;

use App\Models\SystemSetting;

final class InterviewSettings
{
    public const SHORT_ANSWER_WORDS = 20;

    public static function maxFollowUps(): int
    {
        return self::clamp(SystemSetting::get('interview.max_follow_ups', 2), 0, 5);
    }

    public static function sessionTimeoutMinutes(): int
    {
        return self::clamp(SystemSetting::get('interview.session_timeout_minutes', 120), 10, 1440);
    }

    public static function maxAnswerChars(): int
    {
        return self::clamp(SystemSetting::get('interview.max_answer_chars', 2000), 200, 5000);
    }

    private static function clamp(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }
}