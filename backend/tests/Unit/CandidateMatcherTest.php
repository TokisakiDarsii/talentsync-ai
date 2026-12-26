<?php

namespace Tests\Unit;

use App\Enums\EducationLevel;
use App\Enums\MatchLevel;
use App\Services\Matching\CandidateMatcher;
use PHPUnit\Framework\TestCase;

class CandidateMatcherTest extends TestCase
{
    private const WEIGHTS = ['required_skills' => 45, 'preferred_skills' => 15, 'experience' => 25, 'education' => 15];
    private const THRESHOLDS = ['strong' => 75, 'partial' => 50];

    /** @return array{required: list<string>, preferred: list<string>, min_years: int, education: EducationLevel} */
    private function job(array $overrides = []): array
    {
        return array_merge([
            'required' => ['React', 'JavaScript'],
            'preferred' => ['TypeScript'],
            'min_years' => 2,
            'education' => EducationLevel::Bachelor,
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function resume(array $overrides = []): array
    {
        return array_merge([
            'skills' => ['React', 'JavaScript', 'TypeScript'],
            'keywords' => [],
            'certifications' => [],
            'education' => [['institution' => 'X', 'degree' => "Bachelor's degree", 'field' => 'Computer Science', 'year' => '2020']],
            'experience' => [['company' => 'Y', 'title' => 'Developer', 'period' => '2020 - 2023', 'description' => '']],
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function score(array $job = [], array $resume = [], ?array $weights = null): array
    {
        return (new CandidateMatcher())->score($this->job($job), $this->resume($resume), $weights ?? self::WEIGHTS, self::THRESHOLDS);
    }

    private function criterion(array $result, string $key): array
    {
        return collect($result['criteria'])->firstWhere('key', $key);
    }

    public function test_a_candidate_who_meets_everything_scores_100_and_is_a_strong_match(): void
    {
        $result = $this->score();

        $this->assertSame(100, $result['overall']);
        $this->assertSame(MatchLevel::Strong, $result['level']);
        $this->assertSame(['React', 'JavaScript'], $result['matching_skills']);
        $this->assertSame([], $result['missing_skills']);
    }

    public function test_the_weighted_score_is_calculated_from_each_criterion(): void
    {
        // required 1 of 2 = 50, preferred 0 of 1 = 0, experience 100, education 100
        $result = $this->score([], ['skills' => ['React']]);

        $this->assertSame(50, $this->criterion($result, 'required_skills')['score']);
        $this->assertSame(0, $this->criterion($result, 'preferred_skills')['score']);
        $this->assertSame(63, $result['overall']);   // (50*45 + 0*15 + 100*25 + 100*15) / 100 = 62.75
        $this->assertSame(MatchLevel::Partial, $result['level']);
    }

    public function test_criteria_that_do_not_apply_are_left_out_and_the_rest_are_rescaled(): void
    {
        $result = $this->score(['preferred' => []], ['skills' => ['React']]);

        $this->assertNull($this->criterion($result, 'preferred_skills')['score']);
        $this->assertSame(74, $result['overall']);   // (50*45 + 100*25 + 100*15) / 85 = 73.5
    }

    public function test_aliases_and_phrases_match_but_substrings_do_not(): void
    {
        $result = $this->score(
            ['required' => ['JavaScript', 'Tailwind CSS', 'Excel', 'SQL'], 'preferred' => []],
            ['skills' => ['JS', 'tailwind', 'Microsoft Excel', 'MySQL']],
        );

        $this->assertSame(['JavaScript', 'Tailwind CSS', 'Excel'], $result['matching_skills']);
        $this->assertSame(['SQL'], $result['missing_skills'], 'SQL must not be found inside MySQL');
    }

    public function test_keywords_and_certifications_count_as_evidence_of_a_skill(): void
    {
        $result = $this->score(
            ['required' => ['Docker', 'AWS'], 'preferred' => []],
            ['skills' => [], 'keywords' => ['Docker'], 'certifications' => ['AWS']],
        );

        $this->assertSame(100, $this->criterion($result, 'required_skills')['score']);
    }

    public function test_overlapping_jobs_are_not_counted_twice(): void
    {
        $result = $this->score(['min_years' => 3], ['experience' => [
            ['period' => '2020 - 2022'], ['period' => '2021 - 2023'],
        ]]);

        $this->assertSame(3, $result['experience_years']);
        $this->assertSame(100, $this->criterion($result, 'experience')['score']);
    }

    public function test_experience_is_scored_against_the_minimum_and_capped_at_100(): void
    {
        $this->assertSame(50, $this->criterion($this->score(['min_years' => 6]), 'experience')['score']);
        $this->assertSame(100, $this->criterion($this->score(['min_years' => 1]), 'experience')['score']);
    }

    public function test_a_present_job_counts_up_to_this_year(): void
    {
        $start = (int) date('Y') - 4;
        $result = $this->score(['min_years' => 4], ['experience' => [['period' => "{$start} - Present"]]]);

        $this->assertSame(4, $result['experience_years']);
    }

    public function test_unreadable_or_missing_experience_is_not_scored_and_flagged(): void
    {
        $result = $this->score(['min_years' => 2], ['experience' => [['period' => 'a long time']]]);

        $this->assertNull($this->criterion($result, 'experience')['score']);
        $this->assertContains('Years of experience could not be read, so experience was not scored.', $result['review_points']);
        $this->assertNull($this->criterion($this->score(['min_years' => 0]), 'experience')['score']);
    }

    public function test_education_is_compared_by_level(): void
    {
        $degree = fn (string $text) => ['education' => [['institution' => '', 'degree' => $text, 'field' => '', 'year' => '']]];

        $this->assertSame(100, $this->criterion($this->score([], $degree('Master of Science')), 'education')['score']);
        $this->assertSame(60, $this->criterion($this->score([], $degree('Associate degree')), 'education')['score']);
        $this->assertSame(30, $this->criterion($this->score([], $degree('High school')), 'education')['score']);
        $this->assertSame(0, $this->criterion($this->score(['education' => EducationLevel::Master], $degree('High school')), 'education')['score']);
    }

    public function test_education_is_left_out_when_nothing_is_required_or_nothing_was_found(): void
    {
        $this->assertNull($this->criterion($this->score(['education' => EducationLevel::None]), 'education')['score']);

        $result = $this->score([], ['education' => []]);
        $this->assertNull($this->criterion($result, 'education')['score']);
        $this->assertContains('No degree was detected, so education was not scored.', $result['review_points']);
    }

    public function test_levels_follow_the_thresholds(): void
    {
        $weak = $this->score(['required' => ['A', 'B', 'C', 'D'], 'preferred' => []], ['skills' => [], 'experience' => [], 'education' => []]);

        $this->assertSame(0, $weak['overall']);
        $this->assertSame(MatchLevel::Weak, $weak['level']);
    }

    public function test_nothing_to_score_gives_no_score_and_no_level(): void
    {
        $result = $this->score(
            ['required' => [], 'preferred' => [], 'min_years' => 0, 'education' => EducationLevel::None],
            ['skills' => [], 'education' => [], 'experience' => []],
        );

        $this->assertNull($result['overall']);
        $this->assertNull($result['level']);
    }

    public function test_the_recruiter_is_told_what_to_check_by_hand(): void
    {
        $result = $this->score([], ['skills' => ['React'], 'verified' => false, 'confidence' => 0.4]);

        $this->assertContains('The applicant has not confirmed their resume details.', $result['review_points']);
        $this->assertContains('Automatic extraction confidence was 40%. Check the resume itself.', $result['review_points']);
        $this->assertContains('Missing skills may appear under different names. Check the resume before drawing conclusions.', $result['review_points']);
    }

    public function test_old_data_without_the_verified_flag_does_not_trigger_a_false_warning(): void
    {
        $result = $this->score();

        $this->assertNotContains('The applicant has not confirmed their resume details.', $result['review_points']);
    }

    public function test_a_weight_of_zero_removes_a_criterion_from_the_score(): void
    {
        $result = $this->score([], ['skills' => ['React']], ['required_skills' => 0, 'preferred_skills' => 0, 'experience' => 1, 'education' => 1]);

        $this->assertSame(100, $result['overall']);
    }
}