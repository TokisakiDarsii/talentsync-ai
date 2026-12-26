<?php

namespace App\Services\Notifications;

/** Where a notification leads. Mirrors the mapping the web app uses, so an email button opens the same page. */
final class NotificationLinks
{
    /** @param array<string, mixed> $data */
    public static function path(string $role, string $type, array $data): string
    {
        $application = $data['application_id'] ?? null;
        $session = $data['session_id'] ?? null;

        return match (true) {
            str_starts_with($type, 'application_') && $application !== null => "/{$role}/applications/{$application}",
            str_starts_with($type, 'application_') => "/{$role}/applications",
            str_starts_with($type, 'interview_') => "/{$role}/interviews",
            $type === 'ai_interview_invited' && $session !== null => "/applicant/ai-interviews/{$session}",
            in_array($type, ['ai_interview_submitted', 'ai_interview_abandoned'], true) && $session !== null => "/recruiter/ai-interviews/{$session}",
            default => "/{$role}",
        };
    }

    /** @param array<string, mixed> $data */
    public static function url(string $role, string $type, array $data): string
    {
        return rtrim((string) config('recruitai.frontend_url'), '/').self::path($role, $type, $data);
    }

    public static function label(string $type): string
    {
        return match (true) {
            str_starts_with($type, 'application_') => 'View application',
            str_starts_with($type, 'interview_') => 'View interview details',
            $type === 'ai_interview_invited' => 'Open the interview',
            default => 'Open RecruitAI',
        };
    }
}