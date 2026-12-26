<?php

namespace App\Services\Resumes;

use App\Support\SkillVocabulary;

/**
 * Rule-based extraction of the details a recruiter needs from resume text. It is deliberately simple and honest:
 * anything it cannot find stays empty, and the applicant reviews and corrects every field before it is relied on.
 */
class ResumeExtractor
{
    public const MODEL = 'rules-v1';

    private const SECTIONS = [
        'summary' => ['summary', 'professional summary', 'profile', 'objective', 'career objective', 'about me'],
        'experience' => ['experience', 'work experience', 'professional experience', 'employment', 'employment history', 'work history', 'relevant experience'],
        'education' => ['education', 'educational background', 'academic background', 'education and training'],
        'skills' => ['skills', 'technical skills', 'key skills', 'core competencies', 'competencies', 'skills and tools', 'technologies'],
        'certifications' => ['certifications', 'certificates', 'licenses', 'licenses and certifications', 'certifications and training', 'trainings'],
    ];

    private const JOB_WORDS = 'developer|engineer|manager|analyst|designer|assistant|specialist|coordinator|intern|writer|officer|lead|administrator|consultant|technician|supervisor|director|associate|representative|programmer|tester|architect|clerk|teacher|nurse|accountant';
    private const MONTH = '(?:jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\.?';
    private const NAME = '/^\p{Lu}[\p{L}\'.\-]*(?:\s+\p{L}[\p{L}\'.\-]*){1,3}$/u';
    private const INSTITUTION = '/\b(?:university|college|institute|school|academy|polytechnic|universidad)\b/iu';
    private const DEGREE = '/(?<![\p{L}])(?:bachelor(?:\'s)?|master(?:\'s)?|doctorate|doctor of|ph\.?d|associate(?:\'s)?|diploma|mba|high school|secondary|b\.?s\.?c?|m\.?s\.?c?|b\.?a|m\.?a)(?![\p{L}])/iu';

    /** @return array{structured: array<string, mixed>, confidence: float} */
    public function extract(string $text): array
    {
        $lines = $this->lines($text);
        $sections = $this->sections($lines);
        $header = $sections['header'];
        $skills = $this->skills($sections['skills'] ?? [], $text);

        $structured = [
            'full_name' => $this->name($header !== [] ? $header : $lines),
            'email' => $this->email($text),
            'phone' => $this->phone($header, $lines),
            'location' => $this->location($header),
            'summary' => mb_substr(implode(' ', $sections['summary'] ?? []), 0, 1000),
            'skills' => $skills['skills'],
            'education' => $this->education($sections['education'] ?? []),
            'experience' => $this->experience($sections['experience'] ?? []),
            'certifications' => $this->certifications($sections['certifications'] ?? []),
            'keywords' => $skills['keywords'],
        ];

        return ['structured' => $structured, 'confidence' => $this->confidence($structured, $text)];
    }

    /** @return list<string> */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", $text)), fn (string $line) => $line !== ''));
    }

    /**
     * @param  list<string>  $lines
     * @return array<string, list<string>>
     */
    private function sections(array $lines): array
    {
        $sections = ['header' => []];
        $current = 'header';

        foreach ($lines as $line) {
            $key = $this->headingKey($line);
            if ($key !== null) {
                $current = $key;
                $sections[$current] ??= [];

                continue;
            }
            $sections[$current][] = $line;
        }

        return $sections;
    }

    private function headingKey(string $line): ?string
    {
        if (mb_strlen($line) > 40) {
            return null;
        }

        $normal = mb_strtolower((string) preg_replace('/[^\p{L}\s&]/u', ' ', $line));
        $normal = trim((string) preg_replace('/\s+/', ' ', str_replace('&', ' and ', $normal)));

        foreach (self::SECTIONS as $key => $aliases) {
            if (in_array($normal, $aliases, true)) {
                return $key;
            }
        }

        return null;
    }

    /** @param  list<string>  $lines */
    private function name(array $lines): string
    {
        foreach (array_slice($lines, 0, 8) as $line) {
            if (preg_match('/@|\d|https?:|www\./i', $line) || preg_match('/^(resume|curriculum vitae|cv)\b/i', $line)) {
                continue;
            }
            if (preg_match('/\b('.self::JOB_WORDS.')\b/i', $line)) {
                continue;
            }
            if (preg_match(self::NAME, $line)) {
                return $line;
            }
        }

        return '';
    }

    private function email(string $text): string
    {
        if (preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/', $text, $match)) {
            return mb_strtolower($match[0]);
        }

        return '';
    }

    /**
     * @param  list<string>  $header
     * @param  list<string>  $lines
     */
    private function phone(array $header, array $lines): string
    {
        $haystack = implode("\n", array_slice($lines, 0, 20));

        if (preg_match_all('/(?<![\d\-])\+?\d[\d ().\-]{7,18}\d(?![\d\-])/', $haystack, $matches)) {
            foreach ($matches[0] as $candidate) {
                $digits = (string) preg_replace('/\D/', '', $candidate);
                if (strlen($digits) < 9 || strlen($digits) > 13) {
                    continue;
                }

                return trim((string) preg_replace('/\s+/', ' ', $candidate));
            }
        }

        return '';
    }

    /** @param  list<string>  $header */
    private function location(array $header): string
    {
        foreach (array_slice($header, 0, 8) as $line) {
            foreach (preg_split('/\s*[|•·]\s*|\s+-\s+|\s{2,}/u', $line) ?: [] as $part) {
                $part = trim($part);
                if ($part === '' || preg_match('/[@\d]|https?:|www\./i', $part)) {
                    continue;
                }
                if (preg_match('/^\p{Lu}[\p{L}.\' ]{1,40},\s*\p{Lu}[\p{L}.\' ]{1,40}$/u', $part)) {
                    return $part;
                }
            }
        }

        return '';
    }

    /**
     * @param  list<string>  $sectionLines
     * @return array{skills: list<string>, keywords: list<string>}
     */
    private function skills(array $sectionLines, string $text): array
    {
        $tokens = [];

        foreach ($sectionLines as $line) {
            foreach (preg_split('/[,;|•·●▪◦\t]|\s{2,}|\s[-–—]\s/u', $line) ?: [] as $part) {
                $part = (string) preg_replace('/^[\p{L} &\/]{2,25}:\s*/u', '', $part);   // "Languages: PHP" -> "PHP"
                $part = (string) preg_replace('/^[\s\-*•·●▪◦]+|[\s\-*•·●▪◦.]+$/u', '', $part);
                $words = preg_split('/\s+/u', $part, -1, PREG_SPLIT_NO_EMPTY) ?: [];

                if ($part !== '' && mb_strlen($part) >= 2 && mb_strlen($part) <= 40 && count($words) <= 4) {
                    $tokens[] = $part;
                }
            }
        }

        $skills = $this->unique($tokens, 40);
        $found = SkillVocabulary::hits($text);

        // Without a usable skills section, fall back to the technologies mentioned anywhere in the resume.
        if (count($skills) < 3) {
            $skills = $this->unique(array_merge($skills, $found), 40);
        }

        $known = array_map('mb_strtolower', $skills);
        $keywords = array_values(array_filter($found, fn (string $term) => ! in_array(mb_strtolower($term), $known, true)));

        return ['skills' => $skills, 'keywords' => array_slice($keywords, 0, 20)];
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{institution: string, degree: string, field: string, year: string}>
     */
    private function education(array $lines): array
    {
        $blocks = [];
        $current = null;

        foreach ($lines as $line) {
            $hasInstitution = (bool) preg_match(self::INSTITUTION, $line);
            $hasDegree = (bool) preg_match(self::DEGREE, $line);

            $startsNew = $current === null
                || ($hasInstitution && $blocks[$current]['institution'])
                || ($hasDegree && $blocks[$current]['degree'])
                || count($blocks[$current]['lines']) >= 4;

            if ($startsNew) {
                $blocks[] = ['lines' => [], 'institution' => false, 'degree' => false];
                $current = count($blocks) - 1;
            }

            $blocks[$current]['lines'][] = $line;
            $blocks[$current]['institution'] = $blocks[$current]['institution'] || $hasInstitution;
            $blocks[$current]['degree'] = $blocks[$current]['degree'] || $hasDegree;
        }

        $entries = [];
        foreach ($blocks as $block) {
            $institution = '';
            $degreeText = '';

            foreach ($block['lines'] as $line) {
                foreach (preg_split('/\s*[|•]\s*|\s+[-–—]\s+|,\s*/u', $line) ?: [] as $segment) {
                    if ($institution === '' && preg_match(self::INSTITUTION, $segment)) {
                        $institution = $this->tidy($segment);
                    }
                    if ($degreeText === '' && preg_match(self::DEGREE, $segment)) {
                        $degreeText = $this->tidy($segment);
                    }
                }
            }

            if ($institution === '' && $degreeText === '') {
                continue;
            }

            $degree = $degreeText;
            $field = '';
            if (preg_match('/^(.*?)\s+in\s+(.+)$/iu', $degreeText, $parts)) {
                $degree = trim($parts[1]);
                $field = trim($parts[2]);
            }

            $year = '';
            if (preg_match_all('/\b(?:19|20)\d{2}\b/', implode(' ', $block['lines']), $years)) {
                $year = (string) end($years[0]);
            }

            $entries[] = ['institution' => $institution, 'degree' => $degree, 'field' => $field, 'year' => $year];
            if (count($entries) >= 5) {
                break;
            }
        }

        return $entries;
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{company: string, title: string, period: string, description: string}>
     */
    private function experience(array $lines): array
    {
        $rangeLines = [];
        foreach ($lines as $i => $line) {
            if ($this->range($line) !== null) {
                $rangeLines[] = $i;
            }
        }

        $entries = [];
        foreach ($rangeLines as $n => $i) {
            $range = $this->range($lines[$i]);
            $header = $this->tidy(str_replace($range['raw'], ' ', $lines[$i]));

            // A date on a line of its own: the job heading is the line above it.
            if (mb_strlen($header) < 3 && $i > 0 && ! in_array($i - 1, $rangeLines, true) && ! $this->isBullet($lines[$i - 1])) {
                $header = $this->tidy($lines[$i - 1]);
            }

            $next = $rangeLines[$n + 1] ?? count($lines);
            $description = array_slice($lines, $i + 1, $next - $i - 1);

            // The line right before the next date is usually that job's heading, not part of this one.
            if (isset($rangeLines[$n + 1]) && $description !== []) {
                $nextHeader = $this->tidy(str_replace($this->range($lines[$next])['raw'], ' ', $lines[$next]));
                if (mb_strlen($nextHeader) < 3 && ! $this->isBullet(end($description))) {
                    array_pop($description);
                }
            }

            [$title, $company] = $this->titleAndCompany($header);
            $text = trim((string) preg_replace('/\s+/u', ' ', implode(' ', array_map(fn (string $l) => $this->stripBullet($l), $description))));

            $entries[] = [
                'company' => $company,
                'title' => $title,
                'period' => $range['period'],
                'description' => mb_substr($text, 0, 600),
            ];
            if (count($entries) >= 10) {
                break;
            }
        }

        return $entries;
    }

    /** @return array{raw: string, period: string}|null */
    private function range(string $line): ?array
    {
        $month = self::MONTH;
        $pattern = '/((?:'.$month.'\s+)?((?:19|20)\d{2}))\s*(?:-|–|—|to|until)\s*((?:'.$month.'\s+)?((?:19|20)\d{2}|present|current|now|ongoing))/iu';

        if (! preg_match($pattern, $line, $match)) {
            return null;
        }

        $end = $match[4];

        return ['raw' => $match[0], 'period' => $match[2].' - '.(ctype_digit($end) ? $end : 'Present')];
    }

    /** @return array{0: string, 1: string} [title, company] */
    private function titleAndCompany(string $header): array
    {
        $parts = array_values(array_filter(
            array_map('trim', preg_split('/\s+at\s+|\s*[|•]\s*|\s+[-–—]\s+|,\s*/iu', $header) ?: []),
            fn (string $part) => $part !== '',
        ));

        if ($parts === []) {
            return ['', ''];
        }
        if (count($parts) === 1) {
            return [$parts[0], ''];
        }

        $isTitle = fn (string $part) => (bool) preg_match('/\b('.self::JOB_WORDS.')\b/i', $part);

        return ($isTitle($parts[0]) || ! $isTitle($parts[1])) ? [$parts[0], $parts[1]] : [$parts[1], $parts[0]];
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function certifications(array $lines): array
    {
        $items = [];
        foreach ($lines as $line) {
            $item = (string) preg_replace('/[.;]+$/u', '', $this->stripBullet($line));
            if (mb_strlen($item) >= 3 && mb_strlen($item) <= 120) {
                $items[] = $item;
            }
        }

        return $this->unique($items, 20);
    }

    /** @param  array<string, mixed>  $result */
    private function confidence(array $result, string $text): float
    {
        $score = 0.0;
        $score += $result['email'] !== '' ? 0.20 : 0.0;
        $score += $result['phone'] !== '' ? 0.10 : 0.0;
        $score += $result['full_name'] !== '' ? 0.10 : 0.0;
        $score += count($result['skills']) >= 3 ? 0.20 : (count($result['skills']) > 0 ? 0.10 : 0.0);
        $score += $result['experience'] !== [] ? 0.20 : 0.0;
        $score += $result['education'] !== [] ? 0.15 : 0.0;
        $score += mb_strlen($text) >= 300 ? 0.05 : 0.0;

        return round(min(1.0, $score), 2);
    }

    private function isBullet(string $line): bool
    {
        return (bool) preg_match('/^[-*•·●▪◦]/u', $line);
    }

    private function stripBullet(string $line): string
    {
        return (string) preg_replace('/^[\s\-*•·●▪◦]+/u', '', $line);
    }

    // Removes years, "present", brackets and loose punctuation from a fragment.
    private function tidy(string $text): string
    {
        $text = preg_replace('/\b(?:19|20)\d{2}\b/', ' ', $text) ?? $text;
        $text = preg_replace('/\b(?:present|current|now|ongoing)\b/i', ' ', $text) ?? $text;
        $text = str_replace(['(', ')'], ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return (string) preg_replace('/^[\s,;|\-–—•·]+|[\s,;|\-–—•·]+$/u', '', $text);
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private function unique(array $items, int $max): array
    {
        $seen = [];
        $out = [];

        foreach ($items as $item) {
            $key = mb_strtolower($item);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $item;
            if (count($out) >= $max) {
                break;
            }
        }

        return $out;
    }
}