<?php

namespace Tests\Feature\Applications;

use App\Models\RecruiterNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class ApplicationNotesTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    public function test_a_recruiter_adds_and_reads_private_notes(): void
    {
        $recruiter = $this->recruiter();
        $application = $this->applicationFor($this->openJob($recruiter));
        $this->actingAs($recruiter, 'sanctum');

        $this->postJson('/api/applications/'.$application->id.'/notes', ['body' => '  Strong portfolio.  '])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Strong portfolio.')
            ->assertJsonPath('data.author.name', $recruiter->name);

        $this->getJson('/api/applications/'.$application->id.'/notes')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'Strong portfolio.');

        $this->getJson('/api/applications/'.$application->id)->assertJsonCount(1, 'data.notes');

        $this->assertDatabaseHas('audit_logs', ['action' => 'application.note_added', 'user_id' => $recruiter->id]);
        $this->assertDatabaseMissing('audit_logs', ['new_values' => '{"body":"Strong portfolio."}']);
    }

    public function test_applicants_can_never_read_or_write_notes(): void
    {
        $recruiter = $this->recruiter();
        $applicant = $this->applicantWithResume();
        $application = $this->applicationFor($this->openJob($recruiter), $applicant);
        $note = new RecruiterNote(['body' => 'Private remark']);
        $note->forceFill(['application_id' => $application->id, 'author_id' => $recruiter->id])->save();

        $this->actingAs($applicant[0], 'sanctum')->getJson('/api/applications/'.$application->id.'/notes')->assertForbidden();
        $this->actingAs($applicant[0], 'sanctum')->postJson('/api/applications/'.$application->id.'/notes', ['body' => 'Hello'])->assertForbidden();
        $response = $this->actingAs($applicant[0], 'sanctum')->getJson('/api/applications/'.$application->id)->assertOk();

        $this->assertStringNotContainsString('Private remark', $response->getContent());
    }

    public function test_other_recruiters_cannot_see_or_add_notes(): void
    {
        $application = $this->applicationFor($this->openJob());
        $stranger = $this->recruiter();

        $this->actingAs($stranger, 'sanctum')->getJson('/api/applications/'.$application->id.'/notes')->assertNotFound();
        $this->actingAs($stranger, 'sanctum')->postJson('/api/applications/'.$application->id.'/notes', ['body' => 'Hi'])->assertNotFound();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->getJson('/api/applications/'.$application->id.'/notes')->assertForbidden();

        $this->assertSame(0, RecruiterNote::query()->count());
    }

    public function test_notes_are_validated(): void
    {
        $recruiter = $this->recruiter();
        $application = $this->applicationFor($this->openJob($recruiter));
        $this->actingAs($recruiter, 'sanctum');

        $this->postJson('/api/applications/'.$application->id.'/notes', ['body' => ''])->assertStatus(422)->assertJsonValidationErrors(['body']);
        $this->postJson('/api/applications/'.$application->id.'/notes', ['body' => '   '])->assertStatus(422)->assertJsonValidationErrors(['body']);
        $this->postJson('/api/applications/'.$application->id.'/notes', ['body' => str_repeat('a', 1001)])->assertStatus(422)->assertJsonValidationErrors(['body']);
        $this->postJson('/api/applications/'.$application->id.'/notes', [])->assertStatus(422);
    }
}