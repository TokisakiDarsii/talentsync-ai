<?php

namespace Tests\Feature\Resumes;

use App\Enums\ParseStatus;
use App\Enums\SkillSource;
use App\Models\ApplicantProfile;
use App\Models\Resume;
use App\Models\ResumeExtraction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesResumeFiles;
use Tests\TestCase;

class ResumeConfirmTest extends TestCase
{
    use MakesResumeFiles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @return array{0: User, 1: int} */
    private function parsedResume(): array
    {
        $user = User::factory()->applicant()->create();
        $id = $this->actingAs($user, 'sanctum')
            ->postJson('/api/resumes/upload', ['file' => $this->fakeFile('cv.docx', $this->docxBytes($this->sampleResumeLines()))])
            ->assertCreated()->json('data.id');

        return [$user, $id];
    }

    /** @return array<string, mixed> */
    private function details(array $overrides = []): array
    {
        return array_merge([
            'full_name' => ' Maria S. Santos ',
            'email' => 'Maria@Example.com',
            'phone' => '+63 917 123 4567',
            'location' => 'Quezon City',
            'summary' => 'Frontend developer.',
            'skills' => ['React', 'react', ' SQL ', ''],
            'education' => [['institution' => 'PUP', 'degree' => 'BS', 'field' => 'Computer Engineering', 'year' => '2020'], ['institution' => '', 'degree' => '', 'field' => '', 'year' => '']],
            'experience' => [['company' => 'Acme', 'title' => 'Developer', 'period' => '2020 - 2022', 'description' => 'Built things.']],
            'certifications' => ['AWS Cloud Practitioner'],
            'keywords' => ['web development'],
        ], $overrides);
    }

    public function test_confirming_saves_the_cleaned_details_and_marks_the_resume_verified(): void
    {
        [$user, $id] = $this->parsedResume();

        $response = $this->putJson('/api/resumes/'.$id.'/extraction', $this->details())->assertOk();

        $this->assertNotNull($response->json('data.verified_at'));
        $this->assertSame('Maria S. Santos', $response->json('data.extraction.full_name'));
        $this->assertSame('maria@example.com', $response->json('data.extraction.email'));
        $this->assertSame(['React', 'SQL'], $response->json('data.extraction.skills'));
        $this->assertCount(1, $response->json('data.extraction.education'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'resume.extraction_confirmed', 'user_id' => $user->id]);
    }

    public function test_confirmed_skills_are_added_to_the_applicants_profile_once(): void
    {
        [$user, $id] = $this->parsedResume();
        $profile = ApplicantProfile::query()->where('user_id', $user->id)->firstOrFail();
        $profile->skills()->create(['name' => 'SQL', 'source' => SkillSource::Manual->value]);

        $this->putJson('/api/resumes/'.$id.'/extraction', $this->details())->assertOk();
        $this->putJson('/api/resumes/'.$id.'/extraction', $this->details())->assertOk();

        $skills = $profile->skills()->orderBy('name')->get();
        $this->assertSame(['React', 'SQL'], $skills->pluck('name')->all());
        $this->assertSame(SkillSource::Manual, $skills->firstWhere('name', 'SQL')->source, 'existing skills are not overwritten');
        $this->assertSame(SkillSource::Confirmed, $skills->firstWhere('name', 'React')->source);
    }

    public function test_only_the_known_fields_are_stored_and_the_confidence_cannot_be_set(): void
    {
        [, $id] = $this->parsedResume();
        $before = ResumeExtraction::query()->firstOrFail()->confidence;

        $this->putJson('/api/resumes/'.$id.'/extraction', $this->details(['role' => 'admin', 'confidence' => 0.99, 'verified_at' => '2000-01-01']))->assertOk();

        $row = ResumeExtraction::query()->firstOrFail();
        $this->assertArrayNotHasKey('role', $row->structured);
        $this->assertArrayNotHasKey('confidence', $row->structured);
        $this->assertSame($before, $row->confidence);
        $this->assertGreaterThan(2020, $row->verified_at->year);
    }

    public function test_an_invalid_email_is_refused_with_the_message_the_form_shows(): void
    {
        [, $id] = $this->parsedResume();

        $this->putJson('/api/resumes/'.$id.'/extraction', $this->details(['email' => 'not-an-email']))
            ->assertStatus(422)->assertJsonPath('errors.email.0', 'Enter a valid email address.');

        $this->assertNull(ResumeExtraction::query()->firstOrFail()->verified_at);
    }

    public function test_the_details_have_sensible_limits(): void
    {
        [, $id] = $this->parsedResume();

        $this->putJson('/api/resumes/'.$id.'/extraction', $this->details([
            'full_name' => str_repeat('a', 101),
            'skills' => array_fill(0, 61, 'x'),
            'experience' => [['company' => 'A', 'title' => 'B', 'period' => 'C', 'description' => str_repeat('d', 1501)]],
        ]))->assertStatus(422)->assertJsonValidationErrors(['full_name', 'skills', 'experience.0.description']);
    }

    public function test_a_resume_that_is_not_read_yet_cannot_be_confirmed(): void
    {
        $user = User::factory()->applicant()->create();
        $profile = ApplicantProfile::factory()->create(['user_id' => $user->id]);
        $resume = Resume::factory()->create(['applicant_profile_id' => $profile->id]);
        ResumeExtraction::factory()->create(['resume_id' => $resume->id, 'status' => ParseStatus::Pending]);

        $this->actingAs($user, 'sanctum')->putJson('/api/resumes/'.$resume->id.'/extraction', $this->details())
            ->assertStatus(409)->assertJsonPath('message', 'This resume has not finished processing.');
    }

    public function test_only_the_owner_can_confirm(): void
    {
        [, $id] = $this->parsedResume();

        $this->actingAs(User::factory()->applicant()->create(), 'sanctum')->putJson('/api/resumes/'.$id.'/extraction', $this->details())->assertNotFound();
        $this->actingAs(User::factory()->recruiter()->create(), 'sanctum')->putJson('/api/resumes/'.$id.'/extraction', $this->details())->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->putJson('/api/resumes/'.$id.'/extraction', $this->details())->assertForbidden();
    }
}