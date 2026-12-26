<?php

namespace Tests\Concerns;

use App\Enums\ApplicationStatus;
use App\Models\ApplicantProfile;
use App\Models\Application;
use App\Models\JobPosting;
use App\Models\Resume;
use App\Models\ResumeExtraction;
use App\Models\User;

trait MakesRecruitmentData
{
    protected function recruiter(): User
    {
        return User::factory()->recruiter()->create();
    }

    /**
     * @param  list<string>  $required
     * @param  list<string>  $preferred
     */
    protected function openJob(?User $recruiter = null, array $attributes = [], array $required = ['PHP', 'Laravel'], array $preferred = ['Redis']): JobPosting
    {
        $recruiter ??= $this->recruiter();

        return JobPosting::factory()->withSkills($required, $preferred)
            ->create(array_merge(['recruiter_id' => $recruiter->id], $attributes));
    }

    /** @return array{0: User, 1: ApplicantProfile, 2: Resume} An applicant with a parsed, confirmed resume. */
    protected function applicantWithResume(bool $verified = true, array $userAttributes = []): array
    {
        $user = User::factory()->applicant()->create($userAttributes);
        if (! $verified) {
            $user->forceFill(['email_verified_at' => null])->save();
        }
        $profile = ApplicantProfile::factory()->create(['user_id' => $user->id]);
        $resume = Resume::factory()->create(['applicant_profile_id' => $profile->id]);
        ResumeExtraction::factory()->parsed()->verified()->create(['resume_id' => $resume->id]);

        return [$user, $profile, $resume];
    }

    /** @param  array{0: User, 1: ApplicantProfile, 2: Resume}|null  $applicant */
    protected function applicationFor(JobPosting $job, ?array $applicant = null, ApplicationStatus $status = ApplicationStatus::Submitted): Application
    {
        [, $profile, $resume] = $applicant ?? $this->applicantWithResume();

        return Application::factory()->create([
            'job_posting_id' => $job->id,
            'applicant_profile_id' => $profile->id,
            'resume_id' => $resume->id,
            'status' => $status,
        ]);
    }
}