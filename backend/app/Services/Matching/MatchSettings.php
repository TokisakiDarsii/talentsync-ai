<?php

namespace App\Services\Matching;

use App\Models\SystemSetting;

/** The scoring weights and level thresholds. Admin settings win; anything invalid falls back to the defaults. */
final class MatchSettings
{
    public const DEFAULT_WEIGHTS = ['required_skills' => 45, 'preferred_skills' => 15, 'experience' => 25, 'education' => 15];
    public const DEFAULT_THRESHOLDS = ['strong' => 75, 'partial' => 50];

    /** @return array<string, int> */
    public static function weights(): array
    {
        $saved = SystemSetting::get('matching.weights');
        if (! is_array($saved)) {
            return self::DEFAULT_WEIGHTS;
        }

        $weights = [];
        foreach (array_keys(self::DEFAULT_WEIGHTS) as $key) {
            $value = $saved[$key] ?? null;
            if (! is_int($value) || $value < 0 || $value > 100) {
                return self::DEFAULT_WEIGHTS;
            }
            $weights[$key] = $value;
        }

        return array_sum($weights) > 0 ? $weights : self::DEFAULT_WEIGHTS;
    }

    /** @return array{strong: int, partial: int} */
    public static function thresholds(): array
    {
        $saved = SystemSetting::get('matching.thresholds');
        $strong = is_array($saved) ? ($saved['strong'] ?? null) : null;
        $partial = is_array($saved) ? ($saved['partial'] ?? null) : null;

        if (is_int($strong) && is_int($partial) && $partial >= 1 && $strong > $partial && $strong <= 100) {
            return ['strong' => $strong, 'partial' => $partial];
        }

        return self::DEFAULT_THRESHOLDS;
    }
}