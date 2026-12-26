<?php

namespace App\Services\Matching;

use App\Services\Ai\AiInvalidResponseException;
use App\Services\Ai\AiUnavailableException;
use App\Services\Ai\OllamaClient;
use App\Services\Resumes\ResumeExtractor;
use App\Support\SkillVocabulary;

/**
 * Writes the short summary and explanation shown to the recruiter. The AI only receives job-related facts (never a name,
 * contact detail, school or employer) and everything it writes is checked against those facts. If the AI is unavailable
 * or its text does not check out, a rule-based text is used instead.
 */
final class MatchNarrator
{
    public const FALLBACK_NOTE = 'The AI explanation was not available, so a rule-based summary is shown.';
    public const DISCARDED_NOTE = 'The AI text did not match the verified facts, so a rule-based summary is shown.';

    private const SYSTEM = 'You write short, neutral notes that help a recruiter read a candidate\'s resume against a job. '
        .'Use ONLY the facts in the JSON the user sends. Never invent skills, employers, degrees, dates or numbers. '
        .'Never mention or guess the candidate\'s name, age, gender, nationality, religion, health, family situation or any other personal characteristic. '
        .'Do not recommend hiring or rejecting. Do not state any number that is not in the facts. Write plain English. Reply with JSON only.';

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'summary' => ['type' => 'string'],
            'explanation' => ['type' => 'string'],
        ],
        'required' => ['summary', 'explanation'],
    ];

    private const RULES = [
        'summary' => ['required', 'string', 'min:20', 'max:700'],
        'explanation' => ['required', 'string', 'min:20', 'max:900'],
    ];

    private const PROTECTED = '/\b(race|racial|ethnic\w*|religio\w*|muslim|christian|catholic|jewish|hindu|buddhis\w*|gender|age|aged|elderly|young|male|female|man|woman|he|she|his|her|hers|him|pregnan\w*|married|marital|mother|father|wife|husband|disabled|disability|nationality|citizen\w*|lgbt\w*|sexual\w*)\b/i';

    public function __construct(private readonly OllamaClient $ai)
    {
    }

    /**
     * @param  array<string, mixed>  $result  the output of CandidateMatcher
     * @param  array<string, mixed>  $job
     * @param  array<string, mixed>  $snapshot
     * @return array{summary: string, explanation: string, model: string, note: ?string}
     */
    public function narrate(array $result, array $job, array $snapshot): array
    {
        $template = $this->template($result, $job, $snapshot);
        $facts = $this->facts($result, $job, $snapshot);

        try {
            $answer = $this->ai->chatJson(self::SYSTEM, $this->prompt($facts), self::SCHEMA, self::RULES, 450);
        } catch (AiUnavailableException|AiInvalidResponseException) {
            return $template + ['note' => self::FALLBACK_NOTE];
        }

        if (! $this->grounded($answer['summary'].' '.$answer['explanation'], $facts)) {
            return $template + ['note' => self::DISCARDED_NOTE];
        }

        return [
            'summary' => trim($answer['summary']),
            'explanation' => trim($answer['explanation']),
            'model' => app(\App\Services\Ai\AiSettings::class)->model(),
            'note' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function facts(array $result, array $job, array $snapshot): array
    {
        $degrees = [];
        foreach ((array) ($snapshot['education'] ?? []) as $entry) {
            if (is_array($entry) && (($entry['degree'] ?? '') !== '' || ($entry['field'] ?? '') !== '')) {
                $degrees[] = ['degree' => (string) ($entry['degree'] ?? ''), 'field' => (string) ($entry['field'] ?? '')];
            }
        }

        $titles = [];
        foreach ((array) ($snapshot['experience'] ?? []) as $entry) {
            if (is_array($entry) && ($entry['title'] ?? '') !== '') {
                $titles[] = (string) $entry['title'];
            }
        }

        $strings = fn (mixed $list, int $max) => array_slice(array_values(array_filter((array) $list, 'is_string')), 0, $max);

        return [
            'job' => [
                'title' => $job['title'] ?? '',
                'required_skills' => $job['required'],
                'preferred_skills' => $job['preferred'],
                'minimum_years_of_experience' => $job['min_years'],
                'education_required' => str_replace('_', ' ', $job['education']->value),
            ],
            'candidate' => [
                'skills' => $strings($snapshot['skills'] ?? [], 40),
                'other_keywords' => $strings($snapshot['keywords'] ?? [], 20),
                'certifications' => $strings($snapshot['certifications'] ?? [], 15),
                'degrees' => array_slice($degrees, 0, 5),
                'past_job_titles' => array_slice($titles, 0, 8),
                'years_of_experience' => $result['experience_years'],
            ],
            'scores' => [
                'overall' => $result['overall'],
                'by_criterion' => collect($result['criteria'])->mapWithKeys(fn (array $c) => [$c['key'] => $c['score']])->all(),
            ],
            'matched_required_skills' => $result['matching_skills'],
            'missing_required_skills' => $result['missing_skills'],
            'matched_preferred_skills' => $result['preferred_matching'],
            'missing_preferred_skills' => $result['preferred_missing'],
        ];
    }

    private function prompt(array $facts): string
    {
        return "Facts (JSON):\n".json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n\n"
            .'Write a JSON object with two keys. '
            .'"summary": 2 to 3 sentences describing the candidate\'s qualifications that are relevant to this job. '
            .'"explanation": 2 to 4 sentences explaining why the scores are what they are, naming the matched and missing required skills.';
    }

    // Everything the AI wrote must be backed by the facts it was given.
    private function grounded(string $text, array $facts): bool
    {
        if (preg_match(self::PROTECTED, $text) === 1 || preg_match('/@|https?:|www\./i', $text) === 1) {
            return false;
        }

        $encoded = (string) json_encode($facts, JSON_UNESCAPED_UNICODE);

        preg_match_all('/\d+/', $encoded, $allowed);
        preg_match_all('/\d+/', $text, $used);
        if (array_diff($used[0], $allowed[0]) !== []) {
            return false;
        }

        $known = array_map('mb_strtolower', SkillVocabulary::hits($encoded));
        foreach (SkillVocabulary::hits($text) as $skill) {
            if (! in_array(mb_strtolower($skill), $known, true)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{summary: string, explanation: string, model: string} */
    private function template(array $result, array $job, array $snapshot): array
    {
        $count = fn (int $n, string $one, string $many) => "{$n} ".($n === 1 ? $one : $many);
        $required = $job['required'];
        $preferred = $job['preferred'];
        $hit = $result['matching_skills'];
        $miss = $result['missing_skills'];

        $summary = 'The resume lists '.$count(count((array) ($snapshot['skills'] ?? [])), 'skill', 'skills').', '
            .$count(count((array) ($snapshot['experience'] ?? [])), 'work entry', 'work entries').', '
            .$count(count((array) ($snapshot['education'] ?? [])), 'education entry', 'education entries').' and '
            .$count(count((array) ($snapshot['certifications'] ?? [])), 'certification', 'certifications').'.';

        $parts = [
            count($hit).' of '.count($required).' required skills matched'.($hit ? ' ('.implode(', ', $hit).')' : '')
                .($miss ? '; not found: '.implode(', ', $miss) : '').'.',
            $preferred !== [] ? count($result['preferred_matching']).' of '.count($preferred).' preferred skills matched.' : null,
            collect($result['criteria'])->firstWhere('key', 'experience')['detail'],
            collect($result['criteria'])->firstWhere('key', 'education')['detail'],
            'This is a rule-based summary of the resume details, not a hiring decision.',
        ];

        return [
            'summary' => $summary,
            'explanation' => implode(' ', array_filter($parts)),
            'model' => CandidateMatcher::MODEL,
        ];
    }
}