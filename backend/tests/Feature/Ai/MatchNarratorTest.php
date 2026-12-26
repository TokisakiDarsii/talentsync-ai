<?php

namespace Tests\Feature\Ai;

use App\Enums\EducationLevel;
use App\Services\Matching\CandidateMatcher;
use App\Services\Matching\MatchNarrator;
use App\Services\Matching\MatchSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MatchNarratorTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function job(): array
    {
        return [
            'title' => 'Frontend Developer',
            'required' => ['React', 'JavaScript', 'Tailwind CSS'],
            'preferred' => ['TypeScript'],
            'min_years' => 2,
            'education' => EducationLevel::Bachelor,
        ];
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return [
            'full_name' => 'Zelda Zebra',
            'email' => 'zelda@example.com',
            'phone' => '+63 917 555 1212',
            'location' => 'Cebu, Philippines',
            'summary' => 'Mother of three looking for flexible hours.',
            'skills' => ['React', 'JavaScript', 'CSS'],
            'keywords' => [],
            'certifications' => [],
            'education' => [['institution' => 'Cebu Institute of Technology', 'degree' => "Bachelor's degree", 'field' => 'Computer Science', 'year' => '2020']],
            'experience' => [['company' => 'Zebra Labs', 'title' => 'Frontend Developer', 'period' => '2021 - 2024', 'description' => 'Built dashboards for a charity']],
        ];
    }

    /** @return array{summary: string, explanation: string, model: string, note: ?string} */
    private function narrate(): array
    {
        $job = $this->job();
        $snapshot = $this->snapshot();
        $result = (new CandidateMatcher())->score($job, $snapshot, MatchSettings::weights(), MatchSettings::thresholds());

        return app(MatchNarrator::class)->narrate($result, $job, $snapshot);
    }

    private function fakeAnswer(string $summary, string $explanation): void
    {
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer(['summary' => $summary, 'explanation' => $explanation]))]);
    }

    public function test_a_good_answer_is_used_and_nothing_personal_is_sent_to_the_model(): void
    {
        $this->enableAi();
        $this->fakeAnswer(
            'The resume lists React and JavaScript experience that is relevant to this role.',
            'Two of the three required skills were found: React and JavaScript. Tailwind CSS was not found. Experience and education meet the requirements.',
        );

        $text = $this->narrate();

        $this->assertSame('qwen2.5:3b', $text['model']);
        $this->assertNull($text['note']);
        $this->assertStringContainsString('React and JavaScript', $text['summary']);

        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()), 'Tailwind CSS'));
        foreach (['Zelda', 'zelda@example.com', '555 1212', 'Cebu', 'Zebra', 'Mother of three', 'charity', 'Institute of Technology'] as $private) {
            Http::assertNotSent(fn (Request $r) => str_contains(json_encode($r->data()), $private));
        }
    }

    public function test_text_with_an_invented_number_is_discarded(): void
    {
        $this->enableAi();
        $this->fakeAnswer(
            'The candidate has 9 years of React experience and is a strong fit for this role.',
            'React and JavaScript were found, while Tailwind CSS was not found in the resume.',
        );

        $text = $this->narrate();

        $this->assertSame('rules-v1', $text['model']);
        $this->assertSame(MatchNarrator::DISCARDED_NOTE, $text['note']);
    }

    public function test_text_that_mentions_a_skill_that_is_not_in_the_facts_is_discarded(): void
    {
        $this->enableAi();
        $this->fakeAnswer(
            'The resume shows React and JavaScript, plus strong Kubernetes and Docker experience.',
            'Required skills React and JavaScript were found, and Tailwind CSS was not found in the resume.',
        );

        $this->assertSame(MatchNarrator::DISCARDED_NOTE, $this->narrate()['note']);
    }

    public function test_text_about_personal_characteristics_or_with_pronouns_is_discarded(): void
    {
        $this->enableAi();

        foreach ([
            'She has strong React and JavaScript skills that are relevant to this frontend role.',
            'A young candidate whose resume lists React and JavaScript experience for this role.',
            'The resume lists React and JavaScript, and the family situation looks stable for this role.',
        ] as $summary) {
            $this->fakeAnswer($summary, 'React and JavaScript were found while Tailwind CSS was not found in the resume.');
            $this->assertSame(MatchNarrator::DISCARDED_NOTE, $this->narrate()['note'], $summary);
        }
    }

    public function test_text_with_an_email_or_link_is_discarded(): void
    {
        $this->enableAi();
        $this->fakeAnswer(
            'The resume lists React and JavaScript. See https://example.com for the portfolio.',
            'React and JavaScript were found while Tailwind CSS was not found in the resume.',
        );

        $this->assertSame(MatchNarrator::DISCARDED_NOTE, $this->narrate()['note']);
    }

    public function test_a_rule_based_text_is_used_when_the_ai_is_off(): void
    {
        Http::fake();

        $text = $this->narrate();

        $this->assertSame('rules-v1', $text['model']);
        $this->assertSame(MatchNarrator::FALLBACK_NOTE, $text['note']);
        $this->assertStringContainsString('2 of 3 required skills matched (React, JavaScript); not found: Tailwind CSS.', $text['explanation']);
        $this->assertStringContainsString('not a hiring decision', $text['explanation']);
        Http::assertNothingSent();
    }

    public function test_a_rule_based_text_is_used_when_the_ai_cannot_be_reached(): void
    {
        $this->enableAi();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 7: Failed to connect'));

        $this->assertSame(MatchNarrator::FALLBACK_NOTE, $this->narrate()['note']);
    }
}