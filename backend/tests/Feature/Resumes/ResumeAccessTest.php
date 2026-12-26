<?php

namespace Tests\Feature\Resumes;

use App\Enums\ParseStatus;
use App\Models\ApplicantProfile;
use App\Models\Resume;
use App\Models\ResumeExtraction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\MakesRecruitmentData;
use Tests\Concerns\MakesResumeFiles;
use Tests\TestCase;

class ResumeAccessTest extends TestCase
{
    use MakesRecruitmentData, MakesResumeFiles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function storedResume(ApplicantProfile $profile, string $bytes = '%PDF-1.4 demo'): Resume
    {
        $resume = Resume::factory()->create([
            'applicant_profile_id' => $profile->id,
            'original_name' => 'cv.pdf',
            'mime' => 'application/pdf',
            'stored_path' => 'resumes/'.$profile->user_id.'/'.Str::uuid().'.pdf',
        ]);
        ResumeExtraction::factory()->parsed()->verified()->create(['resume_id' => $resume->id]);
        Storage::disk('local')->put($resume->stored_path, $bytes);

        return $resume;
    }

    public function test_the_list_only_has_the_applicants_own_resumes_newest_first(): void
    {
        [$user, $profile] = $this->applicantWithResume();
        $newest = $this->storedResume($profile);
        $this->applicantWithResume();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/resumes')->assertOk()->assertJsonCount(2, 'data');

        $this->assertSame($newest->id, $response->json('data.0.id'));
        $this->assertNotNull($response->json('data.0.extraction.skills'));
    }

    public function test_failed_and_waiting_resumes_show_their_state(): void
    {
        $user = User::factory()->applicant()->create();
        $profile = ApplicantProfile::factory()->create(['user_id' => $user->id]);
        $failed = Resume::factory()->create(['applicant_profile_id' => $profile->id]);
        ResumeExtraction::factory()->failed()->create(['resume_id' => $failed->id]);
        $waiting = Resume::factory()->create(['applicant_profile_id' => $profile->id]);
        ResumeExtraction::factory()->create(['resume_id' => $waiting->id, 'status' => ParseStatus::Processing]);

        $rows = collect($this->actingAs($user, 'sanctum')->getJson('/api/resumes')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame('failed', $rows[$failed->id]['parse_status']);
        $this->assertSame('We could not read text from this file.', $rows[$failed->id]['error']);
        $this->assertNull($rows[$failed->id]['extraction']);
        $this->assertSame('processing', $rows[$waiting->id]['parse_status']);
        $this->assertNull($rows[$waiting->id]['error']);
    }

    public function test_the_owner_can_open_a_resume_and_nobody_else_can(): void
    {
        [$owner, $profile] = $this->applicantWithResume();
        $resume = $this->storedResume($profile);

        $this->actingAs($owner, 'sanctum')->getJson('/api/resumes/'.$resume->id)->assertOk()->assertJsonPath('data.id', $resume->id);
        $this->actingAs($this->applicantWithResume()[0], 'sanctum')->getJson('/api/resumes/'.$resume->id)->assertNotFound();
        $this->actingAs($this->recruiter(), 'sanctum')->getJson('/api/resumes/'.$resume->id)->assertNotFound();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->getJson('/api/resumes/'.$resume->id)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/resumes/'.$resume->id)->assertUnauthorized();
    }

    public function test_a_recruiter_sees_the_file_details_but_not_the_resume_contents(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $resume = $this->storedResume($applicant[1]);
        $this->applicationFor($this->openJob($recruiter), [$applicant[0], $applicant[1], $resume]);

        $this->actingAs($recruiter, 'sanctum')->getJson('/api/resumes/'.$resume->id)
            ->assertOk()
            ->assertJsonPath('data.original_name', 'cv.pdf')
            ->assertJsonPath('data.extraction', null);
    }

    public function test_the_owner_can_download_their_file(): void
    {
        [$owner, $profile] = $this->applicantWithResume();
        $resume = $this->storedResume($profile, '%PDF-1.4 owner bytes');

        $response = $this->actingAs($owner, 'sanctum')->get('/api/resumes/'.$resume->id.'/file')->assertOk();

        $this->assertSame('%PDF-1.4 owner bytes', $response->streamedContent());
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('cv.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'resume.downloaded']);
    }

    public function test_a_recruiter_can_download_a_resume_that_was_sent_to_them_and_it_is_logged(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $resume = $this->storedResume($applicant[1], '%PDF-1.4 for the recruiter');
        $this->applicationFor($this->openJob($recruiter), [$applicant[0], $applicant[1], $resume]);

        $this->actingAs($recruiter, 'sanctum')->get('/api/resumes/'.$resume->id.'/file')
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertDatabaseHas('audit_logs', ['action' => 'resume.downloaded', 'user_id' => $recruiter->id, 'auditable_id' => $resume->id]);
    }

    public function test_nobody_else_can_download_a_file(): void
    {
        [, $profile] = $this->applicantWithResume();
        $resume = $this->storedResume($profile);
        $url = '/api/resumes/'.$resume->id.'/file';

        // A recruiter who received no application with this resume, another applicant, an admin and a visitor.
        $this->actingAs($this->recruiter(), 'sanctum')->getJson($url)->assertNotFound();
        $this->actingAs($this->applicantWithResume()[0], 'sanctum')->getJson($url)->assertNotFound();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->getJson($url)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson($url)->assertUnauthorized();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'resume.downloaded']);
    }

    public function test_a_resume_sent_to_another_recruiter_stays_closed_to_everyone_else(): void
    {
        $applicant = $this->applicantWithResume();
        $resume = $this->storedResume($applicant[1]);
        $this->applicationFor($this->openJob($this->recruiter()), [$applicant[0], $applicant[1], $resume]);

        $this->actingAs($this->recruiter(), 'sanctum')->getJson('/api/resumes/'.$resume->id.'/file')->assertNotFound();
    }

    public function test_a_missing_file_is_reported_cleanly(): void
    {
        [$owner, $profile] = $this->applicantWithResume();
        $resume = $this->storedResume($profile);
        Storage::disk('local')->delete($resume->stored_path);

        $this->actingAs($owner, 'sanctum')->getJson('/api/resumes/'.$resume->id.'/file')
            ->assertNotFound()->assertJsonPath('message', 'The file is no longer available.');
    }
}