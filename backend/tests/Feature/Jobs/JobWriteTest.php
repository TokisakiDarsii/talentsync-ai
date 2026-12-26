<?php

namespace Tests\Feature\Jobs;

use App\Enums\JobStatus;
use App\Models\JobCategory;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class JobWriteTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Frontend Developer',
            'category_id' => JobCategory::factory()->create()->id,  
            'description' => 'Build and maintain our web application interfaces.',
            'required_skills' => ['React', 'JavaScript'],
            'preferred_skills' => ['TypeScript'],
            'education_level' => 'bachelor',
            'min_experience_years' => 2,
            'employment_type' => 'full_time',
            'location' => 'Manila',
            'deadline' => now()->addDays(30)->toDateString(),
            'positions' => 2,
        ], $overrides);
    }

    public function test_a_recruiter_creates_a_draft_they_own(): void
    {
        $recruiter = $this->recruiter();

        $this->actingAs($recruiter, 'sanctum')->postJson('/api/jobs', $this->payload(['recruiter_id' => 999, 'status' => 'published']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.required_skills', ['React', 'JavaScript'])
            ->assertJsonPath('data.preferred_skills', ['TypeScript']);

        $job = JobPosting::query()->firstOrFail();
        $this->assertSame($recruiter->id, $job->recruiter_id);
        $this->assertSame(JobStatus::Draft, $job->status);
        $this->assertNull($job->published_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'job.created', 'user_id' => $recruiter->id]);
    }

    public function test_only_recruiters_can_create_jobs(): void
    {
        $this->postJson('/api/jobs', $this->payload())->assertUnauthorized();
        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->postJson('/api/jobs', $this->payload())->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->postJson('/api/jobs', $this->payload())->assertForbidden();
        $this->assertSame(0, JobPosting::query()->count());
    }

    public function test_the_job_is_validated(): void
    {
        $this->actingAs($this->recruiter(), 'sanctum')->postJson('/api/jobs', $this->payload([
            'title' => '',
            'category_id' => 999999,
            'description' => 'short',
            'required_skills' => [],
            'education_level' => 'phd',
            'deadline' => now()->subDay()->toDateString(),
            'positions' => 0,
            'min_experience_years' => 80,
        ]))->assertStatus(422)->assertJsonValidationErrors([
            'title', 'category_id', 'description', 'required_skills', 'education_level', 'deadline', 'positions', 'min_experience_years',
        ]);
    }

    public function test_inactive_categories_are_refused(): void
    {
        $inactive = JobCategory::factory()->create(['is_active' => false]);

        $this->actingAs($this->recruiter(), 'sanctum')->postJson('/api/jobs', $this->payload(['category_id' => $inactive->id]))
            ->assertStatus(422)->assertJsonValidationErrors(['category_id']);
    }

    public function test_a_skill_cannot_be_both_required_and_preferred(): void
    {
        $this->actingAs($this->recruiter(), 'sanctum')
            ->postJson('/api/jobs', $this->payload(['required_skills' => ['React'], 'preferred_skills' => ['react']]))
            ->assertStatus(422)->assertJsonValidationErrors(['preferred_skills']);
    }

    public function test_skills_are_trimmed_and_deduplicated_ignoring_case(): void
    {
        $this->actingAs($this->recruiter(), 'sanctum')
            ->postJson('/api/jobs', $this->payload(['required_skills' => ['React', '  react  ', 'Java   Script', ''], 'preferred_skills' => []]))
            ->assertCreated()
            ->assertJsonPath('data.required_skills', ['React', 'Java Script']);
    }

    public function test_a_recruiter_updates_their_job_and_replaces_its_skills(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter, [], ['PHP'], ['Redis']);

        $this->actingAs($recruiter, 'sanctum')->putJson('/api/jobs/'.$job->id, $this->payload(['title' => 'Renamed', 'required_skills' => ['Go'], 'preferred_skills' => []]))
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed')
            ->assertJsonPath('data.required_skills', ['Go'])
            ->assertJsonPath('data.preferred_skills', []);

        $this->assertSame(1, $job->skills()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'job.updated', 'user_id' => $recruiter->id]);
    }

    public function test_updating_keeps_the_status_and_the_owner(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter);

        $this->actingAs($recruiter, 'sanctum')->putJson('/api/jobs/'.$job->id, $this->payload(['status' => 'draft', 'recruiter_id' => 999]))->assertOk();

        $job->refresh();
        $this->assertSame(JobStatus::Published, $job->status);
        $this->assertSame($recruiter->id, $job->recruiter_id);
    }

    public function test_other_recruiters_and_applicants_cannot_change_a_job(): void
    {
        $job = $this->openJob();

        $this->actingAs($this->recruiter(), 'sanctum')->putJson('/api/jobs/'.$job->id, $this->payload())->assertNotFound();
        $this->actingAs($this->recruiter(), 'sanctum')->patchJson('/api/jobs/'.$job->id.'/publish', ['published' => false])->assertNotFound();
        $this->actingAs($this->recruiter(), 'sanctum')->deleteJson('/api/jobs/'.$job->id)->assertNotFound();
        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->putJson('/api/jobs/'.$job->id, $this->payload())->assertForbidden();
        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->deleteJson('/api/jobs/'.$job->id)->assertForbidden();

        $this->assertNotSoftDeleted($job);
    }

    public function test_a_job_can_be_published_and_unpublished(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter, ['status' => JobStatus::Draft, 'published_at' => null]);

        $this->actingAs($recruiter, 'sanctum')->patchJson('/api/jobs/'.$job->id.'/publish', ['published' => true])
            ->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertNotNull($job->fresh()->published_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'job.published', 'user_id' => $recruiter->id]);

        $this->actingAs($recruiter, 'sanctum')->patchJson('/api/jobs/'.$job->id.'/publish', ['published' => false])
            ->assertOk()->assertJsonPath('data.status', 'draft');
    }

    public function test_a_job_with_a_past_deadline_cannot_be_published(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter, ['status' => JobStatus::Draft, 'deadline' => now()->subDay()->toDateString()]);

        $this->actingAs($recruiter, 'sanctum')->patchJson('/api/jobs/'.$job->id.'/publish', ['published' => true])
            ->assertStatus(422)
            ->assertJsonPath('errors.deadline.0', 'Update the deadline before publishing.');

        $this->assertSame(JobStatus::Draft, $job->fresh()->status);
    }

    public function test_publishing_needs_a_boolean(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter);

        $this->actingAs($recruiter, 'sanctum')->patchJson('/api/jobs/'.$job->id.'/publish', [])
            ->assertStatus(422)->assertJsonValidationErrors(['published']);
    }

    public function test_deleting_a_job_hides_it_but_keeps_the_row(): void
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter);

        $this->actingAs($recruiter, 'sanctum')->deleteJson('/api/jobs/'.$job->id)->assertNoContent();

        $this->assertSoftDeleted($job);
        $this->actingAs($recruiter, 'sanctum')->getJson('/api/jobs/'.$job->id)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'job.deleted', 'user_id' => $recruiter->id]);
    }
}