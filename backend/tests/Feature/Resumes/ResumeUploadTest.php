<?php

namespace Tests\Feature\Resumes;

use App\Enums\ParseStatus;
use App\Jobs\ParseResumeJob;
use App\Models\ApplicantProfile;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesResumeFiles;
use Tests\TestCase;

class ResumeUploadTest extends TestCase
{
    use MakesResumeFiles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
    }

    private function applicant(): User
    {
        return User::factory()->applicant()->create();
    }

    private function uploadResume(User $user, UploadedFile $file)
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/resumes/upload', ['file' => $file]);
    }

    public function test_a_pdf_is_stored_privately_and_queued_for_reading(): void
    {
        $user = $this->applicant();

        $this->uploadResume($user, $this->fakeFile('Maria CV.pdf', $this->pdfBytes($this->sampleResumeLines())))
            ->assertCreated()
            ->assertJsonPath('data.parse_status', 'pending')
            ->assertJsonPath('data.original_name', 'Maria CV.pdf')
            ->assertJsonPath('data.mime', 'application/pdf')
            ->assertJsonPath('data.extraction', null)
            ->assertJsonPath('data.verified_at', null)
            ->assertJsonMissingPath('data.stored_path');

        $resume = Resume::query()->firstOrFail();
        Storage::disk('local')->assertExists($resume->stored_path);
        $this->assertStringStartsWith('resumes/'.$user->id.'/', $resume->stored_path);
        $this->assertStringEndsWith('.pdf', $resume->stored_path);
        $this->assertStringNotContainsString('Maria', $resume->stored_path);
        $this->assertSame(64, strlen($resume->sha256));
        $this->assertSame(ParseStatus::Pending, $resume->extraction->status);

        Queue::assertPushed(ParseResumeJob::class, fn (ParseResumeJob $job) => $job->resumeId === $resume->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'resume.uploaded', 'user_id' => $user->id]);
    }

    public function test_a_word_document_is_accepted(): void
    {
        $this->uploadResume($this->applicant(), $this->fakeFile('cv.docx', $this->docxBytes(['Hello there'])))
            ->assertCreated()
            ->assertJsonPath('data.mime', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    }

    public function test_the_stored_name_does_not_depend_on_the_uploaded_name(): void
    {
        $this->uploadResume($this->applicant(), $this->fakeFile('../../evil<script>.pdf', $this->pdfBytes(['x'])))
            ->assertCreated()
            ->assertJsonPath('data.original_name', 'evil_script_.pdf');

        $this->assertStringNotContainsString('evil', Resume::query()->firstOrFail()->stored_path);
    }

    public function test_other_file_types_are_refused(): void
    {
        $user = $this->applicant();

        $this->uploadResume($user, UploadedFile::fake()->create('notes.txt', 10))
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Only PDF and DOCX files are accepted.');
        $this->uploadResume($user, $this->fakeFile('old.doc', 'binary'))
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Only PDF and DOCX files are accepted.');

        $this->assertSame(0, Resume::query()->count());
    }

    public function test_an_empty_file_is_refused(): void
    {
        $this->uploadResume($this->applicant(), $this->fakeFile('cv.pdf', ''))
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'This file is empty.');
    }

    public function test_a_file_over_the_size_limit_is_refused(): void
    {
        $this->uploadResume($this->applicant(), UploadedFile::fake()->create('big.pdf', 6000))
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'The file must be 5 MB or smaller.');

        $this->assertSame(0, Resume::query()->count());
    }

    public function test_a_file_that_only_pretends_to_be_a_pdf_or_word_document_is_refused(): void
    {
        $user = $this->applicant();
        $damaged = 'This file looks damaged or is not a real PDF or Word document.';

        $this->uploadResume($user, $this->fakeFile('cv.pdf', 'just some text pretending to be a pdf'))
            ->assertStatus(422)->assertJsonPath('errors.file.0', $damaged);
        $this->uploadResume($user, $this->fakeFile('cv.pdf', $this->docxBytes(['x'])))
            ->assertStatus(422)->assertJsonPath('errors.file.0', $damaged);
        $this->uploadResume($user, $this->fakeFile('cv.docx', 'PK not really a zip'))
            ->assertStatus(422)->assertJsonPath('errors.file.0', $damaged);

        $this->assertSame(0, Resume::query()->count());
    }

    public function test_a_file_is_required(): void
    {
        $this->actingAs($this->applicant(), 'sanctum')->postJson('/api/resumes/upload', [])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Choose a file to upload.');
    }

    public function test_the_same_file_cannot_be_uploaded_twice(): void
    {
        $user = $this->applicant();
        $bytes = $this->pdfBytes(['same content']);

        $this->uploadResume($user, $this->fakeFile('one.pdf', $bytes))->assertCreated();
        $this->uploadResume($user, $this->fakeFile('two.pdf', $bytes))
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'You already uploaded this file.');

        // Another person may upload the same file.
        $this->uploadResume($this->applicant(), $this->fakeFile('one.pdf', $bytes))->assertCreated();
    }

    public function test_an_applicant_can_keep_at_most_ten_resumes(): void
    {
        $user = $this->applicant();
        $profile = ApplicantProfile::factory()->create(['user_id' => $user->id]);
        Resume::factory()->count(10)->create(['applicant_profile_id' => $profile->id]);

        $this->uploadResume($user, $this->fakeFile('eleven.pdf', $this->pdfBytes(['eleventh'])))
            ->assertStatus(422)
            ->assertJsonPath('errors.file.0', 'You can keep up to 10 resumes. Delete one to upload another.');
    }

    public function test_only_applicants_can_upload(): void
    {
        $file = fn () => $this->fakeFile('cv.pdf', $this->pdfBytes(['x']));

        $this->postJson('/api/resumes/upload', ['file' => $file()])->assertUnauthorized();
        $this->uploadResume(User::factory()->recruiter()->create(), $file())->assertForbidden();
        $this->uploadResume(User::factory()->admin()->create(), $file())->assertForbidden();
    }

    public function test_a_bigger_than_expected_request_is_reported_as_a_file_problem(): void
    {
        $this->uploadResume($this->applicant(), UploadedFile::fake()->create('huge.pdf', 9000))
            ->assertStatus(422)->assertJsonValidationErrors(['file']);
    }
}