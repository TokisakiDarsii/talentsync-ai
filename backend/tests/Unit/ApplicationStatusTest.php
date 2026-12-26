<?php

namespace Tests\Unit;

use App\Enums\ApplicationStatus;
use App\Enums\EducationLevel;
use App\Enums\MatchLevel;
use PHPUnit\Framework\TestCase;

class ApplicationStatusTest extends TestCase
{
    public function test_it_has_the_ten_statuses_from_the_spec(): void
    {
        $this->assertCount(10, ApplicationStatus::cases());
        $this->assertSame('Under review', ApplicationStatus::UnderReview->label());
        $this->assertSame('For final evaluation', ApplicationStatus::ForFinalEvaluation->label());
    }

    public function test_recruiters_move_applications_forward_one_step_or_reject(): void
    {
        $this->assertSame([ApplicationStatus::UnderReview, ApplicationStatus::Rejected], ApplicationStatus::Submitted->next());
        $this->assertTrue(ApplicationStatus::Offered->canMoveTo(ApplicationStatus::Hired));
        $this->assertFalse(ApplicationStatus::Submitted->canMoveTo(ApplicationStatus::Hired), 'steps cannot be skipped');
        $this->assertFalse(ApplicationStatus::Shortlisted->canMoveTo(ApplicationStatus::Submitted), 'there is no going back');
    }

    public function test_finished_applications_cannot_change(): void
    {
        foreach ([ApplicationStatus::Hired, ApplicationStatus::Rejected, ApplicationStatus::Withdrawn] as $status) {
            $this->assertTrue($status->isTerminal());
            $this->assertSame([], $status->next());
        }
    }

    public function test_applicants_can_only_withdraw_early_in_the_process(): void
    {
        $this->assertTrue(ApplicationStatus::Submitted->canBeWithdrawn());
        $this->assertTrue(ApplicationStatus::InterviewScheduled->canBeWithdrawn());
        $this->assertFalse(ApplicationStatus::InterviewCompleted->canBeWithdrawn());
        $this->assertFalse(ApplicationStatus::Hired->canBeWithdrawn());
    }

    public function test_typical_paths_follow_the_pipeline(): void
    {
        $this->assertSame([ApplicationStatus::Submitted], ApplicationStatus::typicalPath(ApplicationStatus::Submitted));
        $this->assertCount(8, ApplicationStatus::typicalPath(ApplicationStatus::Hired));
        $this->assertSame(
            [ApplicationStatus::Submitted, ApplicationStatus::UnderReview, ApplicationStatus::Rejected],
            ApplicationStatus::typicalPath(ApplicationStatus::Rejected),
        );
        $this->assertSame(
            [ApplicationStatus::Submitted, ApplicationStatus::Withdrawn],
            ApplicationStatus::typicalPath(ApplicationStatus::Withdrawn),
        );
    }

    public function test_education_levels_are_ordered(): void
    {
        $this->assertLessThan(EducationLevel::Master->rank(), EducationLevel::Bachelor->rank());
        $this->assertSame(0, EducationLevel::None->rank());
    }

    public function test_match_levels_use_the_default_thresholds(): void
    {
        $this->assertSame(MatchLevel::Strong, MatchLevel::fromScore(75));
        $this->assertSame(MatchLevel::Partial, MatchLevel::fromScore(74));
        $this->assertSame(MatchLevel::Partial, MatchLevel::fromScore(50));
        $this->assertSame(MatchLevel::Weak, MatchLevel::fromScore(49));
    }
}