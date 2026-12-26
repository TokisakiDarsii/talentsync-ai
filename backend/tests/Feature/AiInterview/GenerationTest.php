<?php

namespace Tests\Feature\AiInterview;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewSessionStatus;
use App\Events\AiInterviewReady;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesAiInterviews;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

// The test queue runs jobs immediately, so the questions are already there when the response comes back.
class GenerationTest extends TestCase
{
    use MakesAiInterviews, MakesRecruitmentData, RefreshDatabase;

    private function generate(User $recruiter, int $applicationId, array $counts = ['technical_count' => 1, 'behavioral_count' => 1])
    {
        return $this->actingAs($recruiter, 'sanctum')->postJson('/api/ai/interview/generate', ['application_id' => $applicationId] + $counts);
    }

    public function test_without_the_ai_the_questions_come_from_the_job_and_the_interview_is_ready(): void
    {
        Event::fake([AiInterviewReady::class]);
        [$recruiter, , $application, $session] = $this->readyInterview(3, 2);

        $this->assertSame(InterviewSessionStatus::Ready, $session->status);

        $data = $this->getJson('/api/interview-sessions/'.$session->id)->assertOk()->json('data');
        $this->assertSame(5, $data['question_count']);
        $this->assertSame(['technical', 'technical', 'technical', 'behavioral', 'behavioral'], array_column($data['questions'], 'kind'));
        $this->assertSame(['PHP', 'Laravel', 'PHP', 'Teamwork', 'Time management'], array_column($data['questions'], 'competency'));
        $this->assertStringContainsString('PHP', $data['questions'][0]['text']);
        $this->assertStringContainsString('practices', $data['questions'][2]['text'], 'the third question about a skill asks something different');
        $this->assertSame([1, 2, 3, 4, 5], $session->questions()->pluck('position')->all());
        $this->assertSame('generating', 'generating');
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai_interview.generated', 'user_id' => $recruiter->id]);
        Event::assertDispatched(AiInterviewReady::class);
        $this->assertNull($data['evaluation']);
        $this->assertSame($application->id, $data['application_id']);
    }

    public function test_the_ai_questions_are_used_and_the_ai_never_sees_the_applicant(): void
    {
        [$recruiter, , $application] = $this->readyInterview(1, 1, ['name' => 'Zelda Zebra', 'email' => 'zelda@example.com']);
        InterviewSession::query()->delete();
        $this->enableAi();
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer(['questions' => [
            ['kind' => 'technical', 'competency' => 'Laravel queues', 'text' => 'Explain how you would process a slow task in the background with Laravel queues.'],
            ['kind' => 'behavioral', 'competency' => 'Ownership', 'text' => 'Describe a time you took ownership of a problem that was not clearly yours.'],
        ]]))]);

        $this->generate($recruiter, $application->id)->assertStatus(202)->assertJsonPath('data.status', 'ready');

        $texts = InterviewSession::query()->firstOrFail()->questions()->pluck('text')->all();
        $this->assertSame([
            'Explain how you would process a slow task in the background with Laravel queues.',
            'Describe a time you took ownership of a problem that was not clearly yours.',
        ], $texts);

        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()), 'Backend Developer') && str_contains(json_encode($r->data()), 'Laravel'));
        foreach (['Zelda', 'zelda@example.com'] as $private) {
            Http::assertNotSent(fn (Request $r) => str_contains(json_encode($r->data()), $private));
        }
    }

    public function test_a_question_about_personal_matters_is_replaced_by_a_job_question(): void
    {
        [$recruiter, , $application] = $this->readyInterview(1, 1);
        InterviewSession::query()->delete();
        $this->enableAi();
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer(['questions' => [
            ['kind' => 'behavioral', 'competency' => 'Personal', 'text' => 'Are you married, or do you plan to have children in the next few years?'],
            ['kind' => 'technical', 'competency' => 'PHP', 'text' => 'Describe how you would structure a large PHP application so it stays maintainable.'],
        ]]))]);

        $this->generate($recruiter, $application->id)->assertStatus(202);

        $questions = InterviewSession::query()->firstOrFail()->questions()->get();
        $this->assertStringContainsString('maintainable', $questions[0]->text);
        $this->assertSame('Teamwork', $questions[1]->competency, 'the offending question was replaced by a template');
        $this->assertStringNotContainsString('married', $questions->pluck('text')->implode(' '));
    }

    public function test_missing_questions_are_filled_in_and_extra_ones_are_dropped(): void
    {
        [$recruiter, , $application] = $this->readyInterview(1, 1);
        InterviewSession::query()->delete();
        $this->enableAi();
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer(['questions' => [
            ['kind' => 'technical', 'competency' => 'PHP', 'text' => 'Explain how you handle errors and logging in a PHP service.'],
            ['kind' => 'technical', 'competency' => 'PHP', 'text' => 'Describe how you would profile a slow PHP page and fix it.'],
            ['kind' => 'technical', 'competency' => 'PHP', 'text' => 'Tell us how you keep a PHP codebase tested and reliable.'],
        ]]))]);

        $this->generate($recruiter, $application->id, ['technical_count' => 2, 'behavioral_count' => 2])->assertStatus(202);

        $kinds = InterviewSession::query()->firstOrFail()->questions()->pluck('kind')->map->value->all();
        $this->assertSame(['technical', 'technical', 'behavioral', 'behavioral'], $kinds);
    }

    public function test_an_unusable_ai_answer_or_an_unreachable_ai_falls_back_to_the_job_templates(): void
    {
        [$recruiter, , $application] = $this->readyInterview(1, 1);
        InterviewSession::query()->delete();
        $this->enableAi();
        Http::fake(['*/api/chat' => Http::response(['message' => ['role' => 'assistant', 'content' => 'Sorry, I cannot do that.']])]);

        $this->generate($recruiter, $application->id)->assertStatus(202)->assertJsonPath('data.status', 'ready');
        $this->assertSame(2, InterviewSession::query()->firstOrFail()->questions()->count());

        InterviewSession::query()->delete();
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect'));
        $this->generate($recruiter, $application->id)->assertStatus(202)->assertJsonPath('data.status', 'ready');
    }

    public function test_the_counts_are_validated(): void
    {
        [$recruiter, , $application] = $this->readyInterview();
        InterviewSession::query()->delete();

        $this->generate($recruiter, $application->id, ['technical_count' => 0, 'behavioral_count' => 0])
            ->assertStatus(422)->assertJsonPath('errors.total.0', 'Choose between 1 and 8 questions in total.');
        $this->generate($recruiter, $application->id, ['technical_count' => 6, 'behavioral_count' => 6])
            ->assertStatus(422)->assertJsonPath('errors.total.0', 'Choose between 1 and 8 questions in total.');
        $this->generate($recruiter, $application->id, ['technical_count' => 7, 'behavioral_count' => 1])
            ->assertStatus(422)->assertJsonPath('errors.technical_count.0', 'Technical questions must be a whole number from 0 to 6.');
        $this->generate($recruiter, $application->id, ['technical_count' => 'x', 'behavioral_count' => -1])
            ->assertStatus(422)->assertJsonValidationErrors(['technical_count', 'behavioral_count']);
        $this->actingAs($recruiter, 'sanctum')->postJson('/api/ai/interview/generate', [])->assertStatus(422)->assertJsonValidationErrors(['application_id']);
        $this->assertSame(0, InterviewSession::query()->count());
    }

    public function test_one_interview_per_application_and_only_for_active_applications(): void
    {
        [$recruiter, , $application] = $this->readyInterview();

        $this->generate($recruiter, $application->id)->assertStatus(409)->assertJsonPath('message', 'An AI interview already exists for this application.');

        foreach ([ApplicationStatus::Hired, ApplicationStatus::Rejected, ApplicationStatus::Withdrawn] as $status) {
            $closed = $this->applicationFor($this->openJob($recruiter), null, $status);
            $this->generate($recruiter, $closed->id)
                ->assertStatus(422)->assertJsonPath('errors.application_id.0', 'AI interviews are only available for active applications.');
        }
    }

    public function test_only_the_recruiter_who_owns_the_job_can_generate(): void
    {
        [, $applicant, $application] = $this->readyInterview();
        InterviewSession::query()->delete();

        $this->generate($this->recruiter(), $application->id)->assertStatus(422)->assertJsonPath('errors.application_id.0', 'Application not found.');
        $this->actingAs($applicant, 'sanctum')->postJson('/api/ai/interview/generate', ['application_id' => $application->id, 'technical_count' => 1, 'behavioral_count' => 0])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->postJson('/api/ai/interview/generate', ['application_id' => $application->id, 'technical_count' => 1, 'behavioral_count' => 0])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/ai/interview/generate', [])->assertUnauthorized();
        $this->assertSame(0, InterviewSession::query()->count());
    }

    public function test_an_interview_that_has_not_started_can_be_discarded_and_generated_again(): void
    {
        [$recruiter, , $application, $session] = $this->readyInterview();

        $this->actingAs($recruiter, 'sanctum')->deleteJson('/api/interview-sessions/'.$session->id)->assertNoContent();
        $this->assertDatabaseMissing('interview_sessions', ['id' => $session->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai_interview.discarded', 'user_id' => $recruiter->id]);

        $this->generate($recruiter, $application->id)->assertStatus(202);
    }

    public function test_an_interview_that_has_started_cannot_be_discarded(): void
    {
        [$recruiter, $applicant, , $session] = $this->readyInterview();
        $this->actingAs($applicant, 'sanctum')->postJson('/api/interview-sessions/'.$session->id.'/start')->assertOk();

        $this->actingAs($recruiter, 'sanctum')->deleteJson('/api/interview-sessions/'.$session->id)
            ->assertStatus(409)->assertJsonPath('message', 'Only interviews that have not started can be discarded.');
        $this->actingAs($this->recruiter(), 'sanctum')->deleteJson('/api/interview-sessions/'.$session->id)->assertNotFound();
        $this->actingAs($applicant, 'sanctum')->deleteJson('/api/interview-sessions/'.$session->id)->assertForbidden();
    }

    public function test_an_applicant_only_sees_an_interview_once_its_questions_are_ready(): void
    {
        [, $applicant, , $session] = $this->readyInterview();
        $session->forceFill(['status' => InterviewSessionStatus::Generating])->save();

        $this->actingAs($applicant, 'sanctum')->getJson('/api/interview-sessions/'.$session->id)->assertNotFound();
        $this->getJson('/api/interview-sessions')->assertOk()->assertJsonCount(0, 'data');

        $session->forceFill(['status' => InterviewSessionStatus::GenerationFailed])->save();
        $this->getJson('/api/interview-sessions/'.$session->id)->assertNotFound();

        $session->forceFill(['status' => InterviewSessionStatus::Ready])->save();
        $this->getJson('/api/interview-sessions/'.$session->id)->assertOk()->assertJsonPath('data.status', 'ready');
    }

    public function test_the_applicant_view_has_no_questions_and_no_other_private_data(): void
    {
        [, $applicant, , $session] = $this->readyInterview();

        $response = $this->actingAs($applicant, 'sanctum')->getJson('/api/interview-sessions/'.$session->id)
            ->assertOk()
            ->assertJsonPath('data.question_count', 3)
            ->assertJsonPath('data.answered_count', 0)
            ->assertJsonPath('data.job.title', 'Backend Developer')
            ->assertJsonMissingPath('data.questions')
            ->assertJsonMissingPath('data.evaluation')
            ->assertJsonMissingPath('data.recruiter_comment');

        $this->assertStringNotContainsString('Describe a time', $response->getContent());
    }
}