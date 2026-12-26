<?php

namespace Tests\Feature\Resumes;

use App\Enums\ParseStatus;
use App\Models\Resume;
use App\Models\ResumeExtraction;
use App\Models\User;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesResumeFiles;
use Tests\TestCase;

// The test queue runs jobs immediately, so an upload is already read when the response comes back.
class ResumeParseFlowTest extends TestCase
{
    use MakesResumeFiles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function uploadAs(User $user, string $name, string $bytes): int
    {
        return $this->actingAs($user, 'web')
            ->postJson('/api/resumes/upload', ['file' => $this->fakeFile($name, $bytes)])
            ->assertCreated()
            ->json('data.id');
    }

    public function test_a_word_resume_is_read_into_structured_details(): void
    {
        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs($user, 'cv.docx', $this->docxBytes($this->sampleResumeLines()));

        $data = $this->getJson('/api/resumes/'.$id)->assertOk()->assertJsonPath('data.parse_status', 'parsed')->json('data');

        $this->assertNull($data['verified_at']);
        $this->assertNull($data['error']);
        $this->assertSame('Maria Santos', $data['extraction']['full_name']);
        $this->assertSame('maria.santos@example.com', $data['extraction']['email']);
        $this->assertContains('React', $data['extraction']['skills']);
        $this->assertCount(2, $data['extraction']['experience']);
        $this->assertSame('Polytechnic University of the Philippines', $data['extraction']['education'][0]['institution']);
        $this->assertGreaterThan(0.8, $data['extraction']['confidence']);

        $row = ResumeExtraction::query()->firstOrFail();
        $this->assertSame('rules-v1', $row->model);
        $this->assertNotNull($row->parsed_at);
        $this->assertStringContainsString('maria.santos@example.com', $row->raw_text);
    }

    public function test_ollama_results_are_saved_during_resume_parsing(): void
    {
        SystemSetting::put('ai.provider', 'ollama');
        SystemSetting::put('ai.base_url', 'http://127.0.0.1:11434');
        SystemSetting::put('ai.model', 'qwen2.5:3b');

        $aiData = [
            'full_name' => 'Maria Santos',
            'email' => 'maria.santos@example.com',
            'phone' => '09171234567',
            'location' => 'Pampanga, Philippines',
            'summary' => 'Junior Web Developer with Laravel experience.',
            'skills' => ['PHP', 'Laravel', 'React'],
            'education' => [
                [
                    'institution' => 'Polytechnic University of the Philippines',
                    'degree' => 'Bachelor of Science',
                    'field' => 'Information Technology',
                    'year' => '2025',
                ],
            ],
            'experience' => [
                [
                    'company' => 'ABC Solutions',
                    'title' => 'Junior Web Developer',
                    'period' => '2024-2025',
                    'description' => 'Developed web applications.',
                ],
            ],
            'certifications' => [],
            'keywords' => ['web development'],
        ];

        Http::fake([
            '*' => Http::response([
                'response' => json_encode($aiData),
            ], 200),
        ]);

        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs(
            $user,
            'cv.docx',
            $this->docxBytes($this->sampleResumeLines())
        );

        $row = ResumeExtraction::query()->where('resume_id', $id)->firstOrFail();

        $this->assertSame('parsed', $row->status->value ?? $row->status);
        $this->assertSame('ollama:qwen2.5:3b', $row->model);
        $this->assertSame('Maria Santos', $row->structured['full_name']);
        $this->assertSame('maria.santos@example.com', $row->structured['email']);
        $this->assertContains('React', $row->structured['skills']);
        $this->assertNotNull($row->parsed_at);

        Http::assertSent(fn ($request) =>
            str_contains($request->url(), '/api/generate')
        );
    }

    public function test_resume_parsing_falls_back_to_rules_when_ollama_fails(): void
    {
        SystemSetting::put('ai.provider', 'ollama');
        SystemSetting::put('ai.base_url', 'http://127.0.0.1:11434');
        SystemSetting::put('ai.model', 'qwen2.5:3b');

        Http::fake([
            '*' => Http::response(['error' => 'Ollama unavailable'], 500),
        ]);

        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs(
            $user,
            'cv.docx',
            $this->docxBytes($this->sampleResumeLines())
        );

        $row = ResumeExtraction::query()->where('resume_id', $id)->firstOrFail();

        $this->assertSame('parsed', $row->status->value ?? $row->status);
        $this->assertSame('rules-v1', $row->model);
        $this->assertSame('Maria Santos', $row->structured['full_name']);
        $this->assertSame('maria.santos@example.com', $row->structured['email']);
        $this->assertNotNull($row->parsed_at);
        $this->assertNull($row->error);
    }
    public function test_a_pdf_resume_is_read_too(): void
    {
        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs($user, 'cv.pdf', $this->pdfBytes($this->sampleResumeLines()));

        $data = $this->getJson('/api/resumes/'.$id)->assertOk()->assertJsonPath('data.parse_status', 'parsed')->json('data');

        $this->assertSame('maria.santos@example.com', $data['extraction']['email']);
        $this->assertGreaterThan(0, $data['extraction']['confidence']);
    }

    public function test_the_raw_text_is_never_returned(): void
    {
        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs($user, 'cv.docx', $this->docxBytes($this->sampleResumeLines()));

        $body = $this->getJson('/api/resumes/'.$id)->assertOk()->getContent();

        $this->assertStringNotContainsString('raw_text', $body);
        $this->assertStringNotContainsString('stored_path', $body);
    }

    public function test_a_scanned_pdf_fails_with_a_clear_message(): void
    {
        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs($user, 'scan.pdf', $this->pdfBytes([]));

        $this->getJson('/api/resumes/'.$id)
            ->assertOk()
            ->assertJsonPath('data.parse_status', 'failed')
            ->assertJsonPath('data.extraction', null)
            ->assertJson(fn ($json) => $json->where('data.error', fn ($e) => str_contains($e, 'No readable text'))->etc());
    }

    public function test_a_corrupt_pdf_fails_without_crashing(): void
    {
        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs($user, 'broken.pdf', "%PDF-1.4\nthis is not really a pdf, only the header is right");

        $this->getJson('/api/resumes/'.$id)->assertOk()->assertJsonPath('data.parse_status', 'failed');
    }

    public function test_a_failed_resume_can_be_read_again(): void
    {
        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs($user, 'scan.pdf', $this->pdfBytes([]));
        Queue::fake();

        $this->postJson('/api/resumes/'.$id.'/parse')
            ->assertStatus(202)
            ->assertJsonPath('data.parse_status', 'pending')
            ->assertJsonPath('data.error', null);

        Queue::assertPushed(\App\Jobs\ParseResumeJob::class, 1);
    }

    public function test_a_confirmed_resume_cannot_be_overwritten_by_reading_it_again(): void
    {
        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs($user, 'cv.docx', $this->docxBytes($this->sampleResumeLines()));
        $this->putJson('/api/resumes/'.$id.'/extraction', ['full_name' => 'Maria Santos'])->assertOk();
        Queue::fake();

        $this->postJson('/api/resumes/'.$id.'/parse')
            ->assertStatus(409)
            ->assertJsonPath('message', 'This resume was already confirmed. Upload a new file to start again.');
        Queue::assertNothingPushed();
    }

    public function test_a_resume_that_is_being_processed_is_not_started_twice_but_a_stuck_one_can_be(): void
    {
        $user = User::factory()->applicant()->create();
        $id = $this->uploadAs($user, 'scan.pdf', $this->pdfBytes([]));
        $extraction = Resume::query()->findOrFail($id)->extraction;
        Queue::fake();

        $extraction->forceFill(['status' => ParseStatus::Processing])->save();
        $this->postJson('/api/resumes/'.$id.'/parse')
            ->assertStatus(409)->assertJsonPath('message', 'This resume is already being processed.');

        DB::table('resume_extractions')->where('id', $extraction->id)->update(['updated_at' => now()->subHour()]);
        $this->postJson('/api/resumes/'.$id.'/parse')->assertStatus(202);
    }

    public function test_someone_elses_resume_cannot_be_read_again(): void
    {
        $owner = User::factory()->applicant()->create();
        $id = $this->uploadAs($owner, 'scan.pdf', $this->pdfBytes([]));

        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->postJson('/api/resumes/'.$id.'/parse')->assertNotFound();
        $this->actingAs(User::factory()->recruiter()->create(), 'sanctum')->postJson('/api/resumes/'.$id.'/parse')->assertForbidden();
    }
}
