<?php

namespace Tests\Feature\Jobs;

use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Models\JobCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class JobReadTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    public function test_guests_cannot_read_jobs(): void
    {
        $this->getJson('/api/jobs')->assertUnauthorized();
        $this->getJson('/api/job-categories')->assertUnauthorized();
    }

    public function test_applicants_only_see_open_jobs(): void
    {
        $owner = $this->recruiter();
        $this->openJob($owner, ['title' => 'Open job']);
        $this->openJob($owner, ['title' => 'Draft job', 'status' => JobStatus::Draft]);
        $this->openJob($owner, ['title' => 'Closed job', 'deadline' => now()->subDay()->toDateString()]);
        $this->openJob($owner, ['title' => 'Deleted job'])->delete();

        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Open job')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_applicants_do_not_see_how_many_people_applied(): void
    {
        $this->openJob();

        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonMissingPath('data.0.applications_count');
    }

    public function test_has_applied_marks_the_jobs_the_applicant_already_applied_to(): void
    {
        $applied = $this->openJob(null, ['title' => 'Applied']);
        $this->openJob(null, ['title' => 'Not applied']);
        $applicant = $this->applicantWithResume();
        $this->applicationFor($applied, $applicant);

        $rows = collect($this->actingAs($applicant[0], 'sanctum')->getJson('/api/jobs')->assertOk()->json('data'))->keyBy('title');

        $this->assertTrue($rows['Applied']['has_applied']);
        $this->assertFalse($rows['Not applied']['has_applied']);
    }

    public function test_recruiters_only_see_their_own_jobs_in_every_status(): void
    {
        $mine = $this->recruiter();
        $this->openJob($mine, ['title' => 'Mine open']);
        $this->openJob($mine, ['title' => 'Mine draft', 'status' => JobStatus::Draft]);
        $this->openJob($this->recruiter(), ['title' => 'Someone else']);

        $this->actingAs($mine, 'sanctum')->getJson('/api/jobs')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.applications_count', 0);

        $this->actingAs($mine, 'sanctum')->getJson('/api/jobs?status=draft')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Mine draft');
    }

    public function test_admins_can_read_every_job(): void
    {
        $this->openJob(null, ['title' => 'A']);
        $this->openJob(null, ['title' => 'B', 'status' => JobStatus::Draft]);

        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->getJson('/api/jobs')
            ->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_the_status_filter_is_ignored_for_applicants(): void
    {
        $owner = $this->recruiter();
        $this->openJob($owner, ['title' => 'Open job']);
        $this->openJob($owner, ['title' => 'Draft job', 'status' => JobStatus::Draft]);

        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->getJson('/api/jobs?status=draft')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Open job');
    }

    public function test_search_matches_title_description_and_skills(): void
    {
        $this->openJob(null, ['title' => 'Senior Laravel Engineer'], ['PHP'], []);
        $this->openJob(null, ['title' => 'Graphic Designer', 'description' => 'Create posters and brand assets for campaigns.'], ['Photoshop'], []);
        $this->actingAs(User::factory()->applicant()->create(), 'sanctum');

        $this->getJson('/api/jobs?search=laravel')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Senior Laravel Engineer');
        $this->getJson('/api/jobs?search=photoshop')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Graphic Designer');
        $this->getJson('/api/jobs?search=posters')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/jobs?search=nothing-like-this')->assertJsonPath('meta.total', 0);
    }

    public function test_wildcards_in_the_search_are_matched_literally(): void
    {
        $this->openJob(null, ['title' => 'Plain title']);

        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->getJson('/api/jobs?search=%25')
            ->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_jobs_can_be_filtered_by_category_type_and_location(): void
    {
        $design = JobCategory::factory()->create(['name' => 'Design']);
        $this->openJob(null, ['title' => 'Designer', 'category_id' => $design->id, 'employment_type' => EmploymentType::Contract, 'location' => 'Cebu City']);
        $this->openJob(null, ['title' => 'Engineer', 'employment_type' => EmploymentType::FullTime, 'location' => 'Manila']);
        $this->actingAs(User::factory()->applicant()->create(), 'sanctum');

        $this->getJson('/api/jobs?category_id='.$design->id)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Designer');
        $this->getJson('/api/jobs?employment_type=contract')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Designer');
        $this->getJson('/api/jobs?location=ceb')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Designer');
        $this->getJson('/api/jobs?employment_type=not-a-type')->assertJsonPath('meta.total', 0);
    }

    public function test_the_list_is_paginated(): void
    {
        $owner = $this->recruiter();
        foreach (range(1, 5) as $i) {
            $this->openJob($owner, ['title' => "Job {$i}"]);
        }

        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->getJson('/api/jobs?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total', 5);
    }

    public function test_a_job_shows_its_details_and_skills(): void
    {
        $job = $this->openJob(null, [], ['PHP', 'Laravel'], ['Redis']);

        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->getJson('/api/jobs/'.$job->id)
            ->assertOk()
            ->assertJsonPath('data.required_skills', ['PHP', 'Laravel'])
            ->assertJsonPath('data.preferred_skills', ['Redis'])
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.category.id', $job->category_id);
    }

    public function test_applicants_get_a_404_for_drafts_closed_jobs_and_unknown_ids(): void
    {
        $draft = $this->openJob(null, ['status' => JobStatus::Draft]);
        $closed = $this->openJob(null, ['deadline' => now()->subDay()->toDateString()]);
        $this->actingAs(User::factory()->applicant()->create(), 'sanctum');

        $this->getJson('/api/jobs/'.$draft->id)->assertNotFound();
        $this->getJson('/api/jobs/'.$closed->id)->assertNotFound();
        $this->getJson('/api/jobs/999999')->assertNotFound();
    }

    public function test_recruiters_can_open_their_own_drafts_but_not_other_recruiters_jobs(): void
    {
        $owner = $this->recruiter();
        $draft = $this->openJob($owner, ['status' => JobStatus::Draft]);

        $this->actingAs($owner, 'sanctum')->getJson('/api/jobs/'.$draft->id)->assertOk();
        $this->actingAs($this->recruiter(), 'sanctum')->getJson('/api/jobs/'.$draft->id)->assertNotFound();
    }

    public function test_categories_list_only_active_ones_by_name(): void
    {
        JobCategory::factory()->create(['name' => 'Zoology']);
        JobCategory::factory()->create(['name' => 'Accounting']);
        JobCategory::factory()->create(['name' => 'Hidden', 'is_active' => false]);

        $names = $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->getJson('/api/job-categories')
            ->assertOk()->json('data.*.name');

        $this->assertSame(['Accounting', 'Zoology'], $names);
    }
}