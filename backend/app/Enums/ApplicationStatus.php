<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Shortlisted = 'shortlisted';
    case InterviewScheduled = 'interview_scheduled';
    case InterviewCompleted = 'interview_completed';
    case ForFinalEvaluation = 'for_final_evaluation';
    case Offered = 'offered';
    case Hired = 'hired';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    /** @return list<self> Statuses a recruiter may move an application to from this one. */
    public function next(): array
    {
        return match ($this) {
            self::Submitted => [self::UnderReview, self::Rejected],
            self::UnderReview => [self::Shortlisted, self::Rejected],
            self::Shortlisted => [self::InterviewScheduled, self::Rejected],
            self::InterviewScheduled => [self::InterviewCompleted, self::Rejected],
            self::InterviewCompleted => [self::ForFinalEvaluation, self::Rejected],
            self::ForFinalEvaluation => [self::Offered, self::Rejected],
            self::Offered => [self::Hired, self::Rejected],
            default => [],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    public function canBeWithdrawn(): bool
    {
        return in_array($this, [self::Submitted, self::UnderReview, self::Shortlisted, self::InterviewScheduled], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Hired, self::Rejected, self::Withdrawn], true);
    }

    /** @return list<self> The usual route to a status (used by factories and seeders). */
    public static function typicalPath(self $target): array
    {
        $forward = [self::Submitted, self::UnderReview, self::Shortlisted, self::InterviewScheduled, self::InterviewCompleted, self::ForFinalEvaluation, self::Offered, self::Hired];

        return match ($target) {
            self::Rejected => [self::Submitted, self::UnderReview, self::Rejected],
            self::Withdrawn => [self::Submitted, self::Withdrawn],
            default => array_slice($forward, 0, array_search($target, $forward, true) + 1),
        };
    }}
