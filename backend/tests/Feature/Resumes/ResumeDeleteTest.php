<?php

namespace Tests\Feature\Resumes;

use App\Models\Resume;
use App\Models\ResumeExtraction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesRecruitmentData;
use Tests\Concerns\MakesResumeFiles;
use Tests\TestCase;

class ResumeDeleteTest extends TestCase
{
    use MakesRecruitmentData, MakesResumeFiles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
    }

    private function uploaded(User $user): Resume
    {
        $id = $this->actingAs($user, 'sanctum')
            ->postJson('/api/resumes/upload', ['file' => $this->fakeFile('cv.pdf', $this->pdfBytes(['to delete']))])
            ->assertCreated()->json('data.id');

        return Resume::query()->findOrFail($id);
    }

    public function test_deleting_removes_the_file_and_the_row(): void
    {
        $user = User::factory()->applicant()->create();
        $resume = $this->uploaded($user);
        $path = $resume->stored_path;
        Storage::disk('local')->assertExists($path);

        $this->deleteJson('/api/resumes/'.$resume->id)->assertNoContent();

        $this->assertDatabaseMissing('resumes', ['id' => $resume->id]);
        $this->assertSame(0, ResumeExtraction::query()->count());
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'resume.deleted', 'user_id' => $user->id]);
    }

    public function test_a_resume_used_for_an_application_cannot_be_deleted_even_after_withdrawing(): void
    {
        $applicant = $this->applicantWithResume();
        $application = $this->applicationFor($this->openJob(), $applicant);
        $resumeId = $applicant[2]->id;

        $this->actingAs($applicant[0], 'sanctum')->deleteJson('/api/resumes/'.$resumeId)
            ->assertStatus(409)
            ->assertJsonPath('message', 'This resume is attached to an application and cannot be deleted.');

        $application->delete();
        $this->deleteJson('/api/resumes/'.$resumeId)->assertStatus(409);
        $this->assertDatabaseHas('resumes', ['id' => $resumeId]);
    }

    public function test_only_the_owner_can_delete(): void
    {
        $resume = $this->uploaded(User::factory()->applicant()->create());

        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->deleteJson('/api/resumes/'.$resume->id)->assertNotFound();
        $this->actingAs($this->recruiter(), 'sanctum')->deleteJson('/api/resumes/'.$resume->id)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->deleteJson('/api/resumes/'.$resume->id)->assertForbidden();
        $this->assertDatabaseHas('resumes', ['id' => $resume->id]);
    }

    public function test_a_deleted_file_can_be_uploaded_again(): void
    {
        $user = User::factory()->applicant()->create();
        $resume = $this->uploaded($user);
        $this->deleteJson('/api/resumes/'.$resume->id)->assertNoContent();

        $this->postJson('/api/resumes/upload', ['file' => $this->fakeFile('cv.pdf', $this->pdfBytes(['to delete']))])->assertCreated();
    }
}