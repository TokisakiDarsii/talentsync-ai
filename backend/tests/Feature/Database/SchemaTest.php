<?php

namespace Tests\Feature\Database;

use App\Enums\ApplicationStatus;
use App\Enums\SkillType;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\InterviewSchedule;
use App\Models\JobPosting;
use App\Models\JobSkill;
use App\Models\RecruiterNote;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_table_from_the_design_exists(): void
    {
        $tables = [
            'users', 'applicant_profiles', 'recruiter_profiles', 'job_categories', 'job_postings', 'job_skills',
            'applicant_skills', 'resumes', 'resume_extractions', 'applications', 'candidate_match_scores',
            'interview_sessions', 'interview_questions', 'interview_answers', 'interview_evaluations',
            'interview_schedules', 'application_status_histories', 'recruiter_notes', 'notifications',
            'email_logs', 'audit_logs', 'system_settings',
            'sessions', 'password_reset_tokens', 'jobs', 'failed_jobs', 'cache', 'personal_access_tokens',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }
    }

    public function test_role_and_active_flag_cannot_be_mass_assigned(): void
    {
        try {
            $user = User::create(['name' => 'Eve', 'email' => 'eve@example.com', 'password' => 'secret-password', 'role' => 'admin', 'is_active' => false]);
        } catch (MassAssignmentException) {
            $this->assertTrue(true, 'Strict mode rejects the attempt, which is also fine.');

            return;
        }

        $user->refresh();
        $this->assertSame(UserRole::Applicant, $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_database_rejects_a_second_admin(): void
    {
        User::factory()->admin()->create();

        $this->expectException(QueryException::class);

        User::factory()->admin()->create();
    }

    public function test_soft_deleted_admin_still_prevents_a_second_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $admin->delete();

        $this->expectException(QueryException::class);

        User::factory()->admin()->create();
    }
    public function test_an_applicant_cannot_apply_twice_to_the_same_job(): void
    {
        $application = Application::factory()->create();

        $this->expectException(QueryException::class);
        Application::factory()->create([
            'job_posting_id' => $application->job_posting_id,
            'applicant_profile_id' => $application->applicant_profile_id,
        ]);
    }

    public function test_a_resume_used_by_an_application_cannot_be_hard_deleted(): void
    {
        $application = Application::factory()->create();

        $this->expectException(QueryException::class);
        $application->resume->forceDelete();
    }

    public function test_deleting_a_job_for_good_removes_its_skills(): void
    {
        $job = JobPosting::factory()->withSkills(['PHP', 'Laravel'], ['Redis'])->create();
        $this->assertSame(3, $job->skills()->count());

        $job->forceDelete();

        $this->assertSame(0, JobSkill::query()->count());
    }

    public function test_skill_names_are_unique_per_job_ignoring_case(): void
    {
        $job = JobPosting::factory()->create();
        JobSkill::factory()->create(['job_posting_id' => $job->id, 'name' => 'React', 'type' => SkillType::Required]);

        $this->expectException(QueryException::class);
        JobSkill::factory()->create(['job_posting_id' => $job->id, 'name' => 'react', 'type' => SkillType::Preferred]);
    }

    public function test_only_published_jobs_before_their_deadline_are_open(): void
    {
        JobPosting::factory()->create(['title' => 'Open']);
        JobPosting::factory()->draft()->create(['title' => 'Draft']);
        JobPosting::factory()->closed()->create(['title' => 'Closed']);

        $this->assertSame(['Open'], JobPosting::query()->open()->pluck('title')->all());
        $this->assertTrue(JobPosting::query()->where('title', 'Open')->first()->isOpen());
        $this->assertFalse(JobPosting::query()->where('title', 'Closed')->first()->isOpen());
    }

    public function test_a_new_application_gets_a_matching_status_history(): void
    {
        $application = Application::factory()->create(['status' => ApplicationStatus::Shortlisted]);

        $histories = $application->statusHistories()->orderBy('id')->get();
        $this->assertSame(['submitted', 'under_review', 'shortlisted'], $histories->map(fn ($h) => $h->to_status->value)->all());
        $this->assertNull($histories->first()->from_status);
        $this->assertSame($application->applicantProfile->user_id, $histories->first()->changed_by);
        $this->assertSame($application->jobPosting->recruiter_id, $histories->last()->changed_by);
        $this->assertNotNull($application->fresh()->status_changed_at);
    }

    public function test_relationships_connect_the_whole_chain(): void
    {
        $application = Application::factory()->create();
        $schedule = InterviewSchedule::factory()->create(['application_id' => $application->id]);
        RecruiterNote::factory()->create(['application_id' => $application->id]);

        $this->assertTrue($application->jobPosting->recruiter->isRecruiter());
        $this->assertTrue($application->resume->applicantProfile->is($application->applicantProfile));
        $this->assertTrue($application->applicantProfile->user->isApplicant());
        $this->assertTrue($application->interviewSchedules->first()->is($schedule));
        $this->assertCount(1, $application->notes);
    }

    public function test_audit_logs_cannot_be_changed_or_deleted(): void
    {
        $log = AuditLog::factory()->create(['action' => 'user.login']);

        $this->assertFalse($log->update(['action' => 'something.else']));
        $this->assertFalse($log->delete());
        $this->assertSame('user.login', $log->fresh()->action);
        $this->assertSame(1, AuditLog::query()->count());
    }

    public function test_secret_settings_are_encrypted_and_never_serialised(): void
    {
        SystemSetting::put('mail.password', 'smtp-secret', 'mail', true);
        SystemSetting::put('ai.model', 'qwen2.5:3b', 'ai');

        $row = SystemSetting::query()->where('key', 'mail.password')->first();
        $this->assertStringNotContainsString('smtp-secret', $row->getRawOriginal('value'));
        $this->assertSame('smtp-secret', SystemSetting::get('mail.password'));
        $this->assertNull($row->toArray()['value']);

        $this->assertSame('qwen2.5:3b', SystemSetting::get('ai.model'));
        $this->assertSame('fallback', SystemSetting::get('missing.key', 'fallback'));
    }
}