<?php

namespace Tests\Unit;

use App\Support\ProtectedTerms;
use App\Support\Redactor;
use PHPUnit\Framework\TestCase;

class RedactorTest extends TestCase
{
    public function test_emails_links_and_phone_numbers_are_removed(): void
    {
        $text = Redactor::text('Write to zelda@example.com or call +63 917 555 1212, see https://zelda.dev and www.zelda.dev/cv.');

        $this->assertStringNotContainsString('zelda', $text);
        $this->assertStringNotContainsString('555', $text);
        $this->assertStringContainsString('[email removed]', $text);
        $this->assertStringContainsString('[number removed]', $text);
        $this->assertStringContainsString('[link removed]', $text);
    }

    public function test_years_and_ranges_are_left_alone(): void
    {
        $this->assertSame('I worked there from 2019 - 2021 and led 12 people.', Redactor::text('I worked there from 2019 - 2021 and led 12 people.'));
    }

    public function test_questions_about_personal_characteristics_are_recognised(): void
    {
        $this->assertTrue(ProtectedTerms::inQuestion('Are you married or planning to have children?'));
        $this->assertTrue(ProtectedTerms::inQuestion('How old are you?'));
        $this->assertFalse(ProtectedTerms::inQuestion('Explain how you have used PHP in a project, and describe one challenge you faced.'));
        $this->assertFalse(ProtectedTerms::inQuestion('How do you manage a team of developers?'), 'manage and manager are not "man"');
    }

    public function test_a_summary_may_repeat_a_trait_the_applicant_wrote_but_not_invent_one(): void
    {
        $this->assertFalse(ProtectedTerms::invented('The candidate volunteers at a Christian charity.', 'I volunteer at a Christian charity every weekend.'));
        $this->assertTrue(ProtectedTerms::invented('A young candidate with React experience.', 'I used React for two years.'));
    }
}