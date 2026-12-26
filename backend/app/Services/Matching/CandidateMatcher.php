<?php

namespace App\Services\Matching;

use App\Enums\EducationLevel;
use App\Enums\MatchLevel;

/**
 * Scores a candidate against a job from job-related criteria only: skills, experience and education.
 * Names, contact details, schools, employers and free text are never inputs. The score is calculated here, by rules.
 * The AI never changes it.
 */
final class CandidateMatcher
{
    public const MODEL = 'rules-v1';

    private const LABELS = [
        'required_skills' => 'Required skills',
        'preferred_skills' => 'Preferred skills',
        'experience' => 'Relevant experience',
        'education' => 'Education',
    ];

    private const ALIASES = [
        'js' => 'javascript', 'ts' => 'typescript', 'reactjs' => 'react', 'react.js' => 'react',
        'nodejs' => 'node.js', 'node' => 'node.js', 'vuejs' => 'vue', 'vue.js' => 'vue',
        'tailwind' => 'tailwind css', 'tailwindcss' => 'tailwind css', 'postgres' => 'postgresql',
    ];

    private const EDUCATION_LABELS = ['No requirement', 'High school', 'Associate degree', "Bachelor's degree", "Master's degree", 'Doctorate'];

    /**
     * @param  array{required: list<string>, preferred: list<string>, min_years: int, education: EducationLevel}  $job
     * @param  array<string, mixed>  $snapshot  the resume details stored with the application
     * @param  array<string, int>  $weights
     * @param  array{strong: int, partial: int}  $thresholds
     * @return array<string, mixed>
     */
    public function score(array $job, array $snapshot, array $weights, array $thresholds): array
    {
        $terms = $this->terms($snapshot);
        $has = fn (string $skill) => $this->hasSkill($terms, $skill);

        $required = $job['required'];
        $preferred = $job['preferred'];
        $reqHit = array_values(array_filter($required, $has));
        $reqMiss = array_values(array_filter($required, fn (string $s) => ! $has($s)));
        $prefHit = array_values(array_filter($preferred, $has));
        $prefMiss = array_values(array_filter($preferred, fn (string $s) => ! $has($s)));

        $have = $this->years(is_array($snapshot['experience'] ?? null) ? $snapshot['experience'] : []);
        $need = $job['min_years'];
        $found = $this->highestDegree(is_array($snapshot['education'] ?? null) ? $snapshot['education'] : []);
        $needRank = $job['education']->rank();

        $raw = [
            'required_skills' => [
                'score' => $required === [] ? null : (int) round(count($reqHit) / count($required) * 100),
                'detail' => count($reqHit).' of '.count($required).' required skills found in the resume.',
            ],
            'preferred_skills' => [
                'score' => $preferred === [] ? null : (int) round(count($prefHit) / count($preferred) * 100),
                'detail' => $preferred === [] ? 'This job lists no preferred skills.' : count($prefHit).' of '.count($preferred).' preferred skills found.',
            ],
            'experience' => match (true) {
                $need === 0 => ['score' => null, 'detail' => 'This job has no minimum experience requirement.'],
                $have === null => ['score' => null, 'detail' => 'Years of experience could not be read from the resume.'],
                default => [
                    'score' => min(100, (int) round($have / $need * 100)),
                    'detail' => "About {$have} year".($have === 1 ? '' : 's')." found against {$need} required (estimated from the listed periods).",
                ],
            },
            'education' => match (true) {
                $needRank === 0 => ['score' => null, 'detail' => 'This job has no education requirement.'],
                $found === null => ['score' => null, 'detail' => 'No degree was found in the resume details.'],
                default => [
                    'score' => $found >= $needRank ? 100 : ($found === $needRank - 1 ? 60 : ($found === $needRank - 2 ? 30 : 0)),
                    'detail' => 'Highest level found: '.self::EDUCATION_LABELS[$found].'. Required: '.self::EDUCATION_LABELS[$needRank].'.',
                ],
            },
        ];

        $criteria = [];
        foreach (self::LABELS as $key => $label) {
            $criteria[] = ['key' => $key, 'label' => $label, 'weight' => $weights[$key] ?? 0] + $raw[$key];
        }

        // Criteria that do not apply (or cannot be read) are left out and the rest are rescaled.
        $applicable = array_filter($criteria, fn (array $c) => $c['score'] !== null && $c['weight'] > 0);
        $totalWeight = array_sum(array_column($applicable, 'weight'));
        $overall = $totalWeight > 0
            ? (int) round(array_sum(array_map(fn (array $c) => $c['score'] * $c['weight'], $applicable)) / $totalWeight)
            : null;

        return [
            'overall' => $overall,
            'level' => $overall === null ? null : MatchLevel::fromScore($overall, $thresholds['strong'], $thresholds['partial']),
            'criteria' => $criteria,
            'matching_skills' => $reqHit,
            'missing_skills' => $reqMiss,
            'preferred_matching' => $prefHit,
            'preferred_missing' => $prefMiss,
            'experience_years' => $have,
            'highest_degree' => $found === null ? null : self::EDUCATION_LABELS[$found],
            'strengths' => $this->strengths($required, $reqHit, $preferred, $prefHit, $have, $need),
            'review_points' => $this->reviewPoints($snapshot, $reqMiss, $have, $need, $found, $needRank),
        ];
    }

    /** @return list<string> */
    private function terms(array $snapshot): array
    {
        $list = array_merge(
            (array) ($snapshot['skills'] ?? []),
            (array) ($snapshot['keywords'] ?? []),
            (array) ($snapshot['certifications'] ?? []),
        );

        $terms = [];
        foreach ($list as $term) {
            if (is_string($term) && trim($term) !== '') {
                $terms[] = $this->norm($term);
            }
        }

        return array_values(array_unique($terms));
    }

    private function norm(string $text): string
    {
        $key = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));

        return self::ALIASES[$key] ?? $key;
    }

    // "Excel" is found in "Microsoft Excel", but "SQL" is never found inside "MySQL": only whole words count.
    /** @param  list<string>  $terms */
    private function hasSkill(array $terms, string $skill): bool
    {
        $needle = $this->norm($skill);

        foreach ($terms as $term) {
            if ($term === $needle || str_contains(' '.$term.' ', ' '.$needle.' ')) {
                return true;
            }
        }

        return false;
    }

    // Overlapping jobs are not counted twice.
    private function years(array $experience): ?int
    {
        $thisYear = (int) date('Y');
        $ranges = [];

        foreach ($experience as $entry) {
            $period = is_array($entry) ? (string) ($entry['period'] ?? '') : '';
            if (preg_match('/((?:19|20)\d{2})\s*(?:-|–|—|to|until)\s*((?:19|20)\d{2}|present|current|now|ongoing)/iu', $period, $m)) {
                $start = (int) $m[1];
                $end = ctype_digit($m[2]) ? (int) $m[2] : $thisYear;
                if ($end >= $start && $start <= $thisYear) {
                    $ranges[] = [$start, min($end, $thisYear)];
                }
            }
        }

        if ($ranges === []) {
            return null;
        }

        usort($ranges, fn (array $a, array $b) => $a[0] <=> $b[0]);
        [$currentStart, $currentEnd] = $ranges[0];
        $total = 0;

        foreach (array_slice($ranges, 1) as [$start, $end]) {
            if ($start <= $currentEnd) {
                $currentEnd = max($currentEnd, $end);
            } else {
                $total += $currentEnd - $currentStart;
                [$currentStart, $currentEnd] = [$start, $end];
            }
        }

        return $total + ($currentEnd - $currentStart);
    }

    private function highestDegree(array $education): ?int
    {
        $best = 0;
        foreach ($education as $entry) {
            if (is_array($entry)) {
                $best = max($best, $this->degreeRank(trim(($entry['degree'] ?? '').' '.($entry['field'] ?? ''))));
            }
        }

        return $best > 0 ? $best : null;
    }

    private function degreeRank(string $text): int
    {
        return match (true) {
            preg_match('/ph\.?d|doctor/i', $text) === 1 => 5,
            preg_match('/master|\bmba\b|\bm\.?s\.?c?\b|\bm\.?a\b/i', $text) === 1 => 4,
            preg_match('/bachelor|\bb\.?s\.?c?\b|\bb\.?a\b/i', $text) === 1 => 3,
            preg_match('/associate|diploma/i', $text) === 1 => 2,
            preg_match('/high school|secondary/i', $text) === 1 => 1,
            default => 0,
        };
    }

    /**
     * @param  list<string>  $required
     * @param  list<string>  $reqHit
     * @param  list<string>  $preferred
     * @param  list<string>  $prefHit
     * @return list<string>
     */
    private function strengths(array $required, array $reqHit, array $preferred, array $prefHit, ?int $have, int $need): array
    {
        $strengths = [];
        if ($reqHit !== []) {
            $strengths[] = 'Matches '.count($reqHit).' of '.count($required).' required skills.';
        }
        if ($prefHit !== []) {
            $strengths[] = 'Also has '.count($prefHit).' preferred skill'.(count($prefHit) === 1 ? '' : 's').'.';
        }
        if ($have !== null && $need > 0 && $have >= $need) {
            $strengths[] = 'Meets the minimum experience.';
        }

        return $strengths;
    }

    /**
     * @param  list<string>  $reqMiss
     * @return list<string>
     */
    private function reviewPoints(array $snapshot, array $reqMiss, ?int $have, int $need, ?int $found, int $needRank): array
    {
        $points = [];

        // Older sample data has no such flags; only warn when the information is really there.
        if (array_key_exists('verified', $snapshot) && ! $snapshot['verified']) {
            $points[] = 'The applicant has not confirmed their resume details.';
        }
        $confidence = $snapshot['confidence'] ?? null;
        if (is_numeric($confidence) && $confidence < 0.7) {
            $points[] = 'Automatic extraction confidence was '.(int) round($confidence * 100).'%. Check the resume itself.';
        }
        if ($reqMiss !== []) {
            $points[] = 'Missing skills may appear under different names. Check the resume before drawing conclusions.';
        }
        if ($have === null && $need > 0) {
            $points[] = 'Years of experience could not be read, so experience was not scored.';
        }
        if ($found === null && $needRank > 0) {
            $points[] = 'No degree was detected, so education was not scored.';
        }
        if ($have !== null && $need > 0) {
            $points[] = 'Years of experience are estimated from the listed periods.';
        }

        return $points;
    }
}