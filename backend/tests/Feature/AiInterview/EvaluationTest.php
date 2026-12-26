<?php

namespace Tests\Feature\AiInterview;

use App\Enums\EvaluationStatus;
use App\Enums\InterviewSessionStatus;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesAiInterviews;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class EvaluationTest extends TestCase
{
    use MakesAiInterviews, MakesRecruitmentData, RefreshDatabase;

    /** @return array<string, mixed> */
    private function scores(array $overrides = []): array
    {
        return array_merge([
            'summary' => 'The candidate describes designing a service and measuring the result.',
            'relevance' => 4, 'technical_accuracy' => 4, 'problem_solving' => 4, 'communication' => 4, 'completeness' => 4,
        ], $overrides);
    }

    /** A finished interview (two technical questions and one behavioral one), not evaluated yet because the AI was off. */
    private function finished(array $answers = []): array
    {
        [$recruiter, $applicant, $application, $session] = $this->readyInterview(2, 1, ['name' => 'Zelda Zebra', 'email' => 'zelda@example.com']);

        $this->actingAs($applicant, 'sanctum')->postJson('/api/interview-sessions/'.$session->id.'/start')->assertOk();
        foreach ($session->questions()->get() as $i => $question) {
            $this->postJson('/api/interview-sessions/'.$session->id.'/answers', [
                'question_id' => $question->id,
                'answer' => $answers[$i] ?? $this->longAnswer(),
            ])->assertOk();
        }
        $this->postJson('/api/interview-sessions/'.$session->id.'/submit')->assertOk();

        return [$recruiter, $applicant, $application, $session->fresh()];
    }

    private function evaluate(User $recruiter, InterviewSession $session)
    {
        return $this->actingAs($recruiter, 'sanctum')->postJson('/api/ai/interview/evaluate', ['session_id' => $session->id]);
    }

    public function test_a_finished_interview_is_evaluated_on_five_criteria_with_averages_worked_out_by_rules(): void
    {
        [$recruiter, , , $session] = $this->finished();
        $this->assertSame(EvaluationStatus::Failed, $session->evaluation_status);

        $this->enableAi();
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer($this->scores()))]);
        $this->evaluate($recruiter, $session)->assertStatus(202);

        $data = $this->getJson('/api/interview-sessions/'.$session->id)->assertOk()
            ->assertJsonPath('data.evaluation_status', 'completed')
            ->json('data.evaluation');

        $this->assertEquals(4.0, $data['overall']);
        $this->assertSame(['relevance', 'technical_accuracy', 'problem_solving', 'communication', 'completeness'], array_column($data['criteria'], 'key'));
        $this->assertEquals([4, 4, 4, 4, 4], array_column($data['criteria'], 'score'));
        $this->assertCount(3, $data['answers']);
        $this->assertNull($data['answers'][2]['scores']['technical_accuracy'], 'a behavioral question has no technical accuracy');
        $this->assertSame(4, $data['answers'][0]['scores']['technical_accuracy']);
        $this->assertCount(5, $data['strengths']);
        $this->assertSame([], $data['concerns']);
        $this->assertStringContainsString('not a hiring decision', $data['disclaimer']);
        $this->assertSame('qwen2.5:3b', $data['model']);
        $this->assertSame(InterviewSessionStatus::Submitted, $session->fresh()->status, 'an evaluation never changes anything else');
    }

    public function test_weak_scores_become_concerns_and_suggestions_for_the_recruiter(): void
    {
        [$recruiter, , , $session] = $this->finished();
        $this->enableAi();
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer($this->scores(['relevance' => 2, 'completeness' => 1])))]);
        $this->evaluate($recruiter, $session)->assertStatus(202);

        $data = $this->getJson('/api/interview-sessions/'.$session->id)->json('data.evaluation');

        $this->assertContains('Relevance was weak in several answers (average 2/5).', $data['concerns']);
        $this->assertContains('Ask the candidate to elaborate on PHP with a concrete example.', $data['suggestions']);
        $this->assertContains('Ask the candidate to elaborate on Laravel with a concrete example.', $data['suggestions']);
    }

    public function test_the_ai_sees_the_job_the_question_and_the_answer_but_never_who_wrote_it(): void
    {
        [$recruiter, , , $session] = $this->finished([
            'You can email me at zelda@example.com or call +63 917 555 1212 about my PHP work, see https://zelda.dev. I usually explain my approach, testing process, and results during technical interviews.',
        ]);
        $this->enableAi();
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer($this->scores()))]);

        $this->evaluate($recruiter, $session)->assertStatus(202);

        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()), 'Backend Developer'));
        foreach (['Zelda', 'zelda@example.com', '555 1212', 'zelda.dev'] as $private) {
            Http::assertNotSent(fn (Request $r) => str_contains(json_encode($r->data()), $private));
        }
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()), '[email removed]'));
    }

    public function test_without_the_ai_the_evaluation_fails_cleanly_and_no_scores_are_invented(): void
    {
        [$recruiter, , , $session] = $this->finished();

        $data = $this->actingAs($recruiter, 'sanctum')->getJson('/api/interview-sessions/'.$session->id)->assertOk()
            ->assertJsonPath('data.evaluation_status', 'failed')
            ->assertJsonPath('data.evaluation', null)
            ->json('data');

        $this->assertCount(3, $data['answers'], 'the transcript is always readable');
        $this->assertSame(0, DB::table('interview_evaluations')->count());
    }

    public function test_a_failed_evaluation_can_be_run_again_once_the_ai_is_back(): void
    {
        [$recruiter, , , $session] = $this->finished();
        $this->enableAi();

        $serviceAvailable = false;

        Http::fake(function () use (&$serviceAvailable) {
            if (! $serviceAvailable) {
                throw new ConnectionException('cURL error 7: Failed to connect');
            }

            return Http::response($this->ollamaAnswer($this->scores()));
        });

        $this->evaluate($recruiter, $session)->assertStatus(202);
        $this->assertSame(EvaluationStatus::Failed, $session->fresh()->evaluation_status);

        $serviceAvailable = true;
        \Illuminate\Support\Facades\Cache::forget('ai.ollama.down');

        $this->evaluate($recruiter, $session)->assertStatus(202);

        $this->assertSame(EvaluationStatus::Completed, $session->fresh()->evaluation_status);
        $this->evaluate($recruiter, $session)->assertStatus(409)->assertJsonPath('message', 'This interview has already been evaluated.');
    }

    public function test_one_answer_the_ai_cannot_score_does_not_sink_the_others(): void
    {
        [$recruiter, , , $session] = $this->finished();
        $this->enableAi();
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;

            // The first answer gets unusable replies (scores out of range), the rest are fine.
            return $calls <= 2
                ? Http::response($this->ollamaAnswer($this->scores(['relevance' => 9])))
                : Http::response($this->ollamaAnswer($this->scores()));
        });

        $this->evaluate($recruiter, $session)->assertStatus(202);

        $data = $this->getJson('/api/interview-sessions/'.$session->id)->assertJsonPath('data.evaluation_status', 'completed')->json('data.evaluation');
        $this->assertNull($data['answers'][0]['scores']);
        $this->assertSame(4, $data['answers'][1]['scores']['relevance']);
        $this->assertContains('One answer could not be evaluated automatically.', $data['concerns']);
        $this->assertEquals(4.0, $data['overall']);
    }

    public function test_if_no_answer_can_be_scored_the_evaluation_fails(): void
    {
        [$recruiter, , , $session] = $this->finished();
        $this->enableAi();
        Http::fake(['*/api/chat' => Http::response(['message' => ['role' => 'assistant', 'content' => 'I refuse.']])]);

        $this->evaluate($recruiter, $session)->assertStatus(202);

        $this->assertSame(EvaluationStatus::Failed, $session->fresh()->evaluation_status);
        $this->assertSame(0, DB::table('interview_evaluations')->count());
    }

    public function test_a_summary_that_invents_a_personal_trait_is_replaced(): void
    {
        [$recruiter, , , $session] = $this->finished();
        $this->enableAi();
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer($this->scores(['summary' => 'A young candidate who designed a service and measured the result.'])))]);

        $this->evaluate($recruiter, $session)->assertStatus(202);

        $summary = $this->getJson('/api/interview-sessions/'.$session->id)->json('data.evaluation.answers.0.summary');
        $this->assertStringNotContainsString('young', $summary);
        $this->assertStringContainsString('Read it in the transcript', $summary);
    }

    public function test_only_a_submitted_interview_can_be_evaluated_and_only_by_its_recruiter(): void
    {
        [$recruiter, $applicant, , $ready] = $this->readyInterview();

        $this->evaluate($recruiter, $ready)->assertStatus(409)->assertJsonPath('message', 'Only submitted interviews can be evaluated.');

        [$owner, , , $session] = $this->finished();
        $this->evaluate($this->recruiter(), $session)->assertNotFound();
        $this->actingAs($applicant, 'sanctum')->postJson('/api/ai/interview/evaluate', ['session_id' => $session->id])->assertForbidden();
        $this->actingAs($owner, 'sanctum')->postJson('/api/ai/interview/evaluate', [])->assertStatus(422)->assertJsonValidationErrors(['session_id']);
    }

    public function test_an_evaluation_that_is_running_is_not_started_twice_but_a_stuck_one_can_be(): void
    {
        [$recruiter, , , $session] = $this->finished();
        $session->forceFill(['evaluation_status' => EvaluationStatus::Processing])->save();

        $this->evaluate($recruiter, $session)->assertStatus(409)->assertJsonPath('message', 'The evaluation is already running.');

        DB::table('interview_sessions')->where('id', $session->id)->update(['updated_at' => now()->subHour()]);
        $this->evaluate($recruiter, $session)->assertStatus(202);
    }

    public function test_the_recruiter_records_their_own_review_and_it_changes_nothing_else(): void
    {
        [$recruiter, , $application, $session] = $this->finished();
        $url = '/api/interview-sessions/'.$session->id.'/review';

        $this->actingAs($recruiter, 'sanctum')->putJson($url, ['comment' => '  Solid on PHP, vague on testing.  '])
            ->assertOk()
            ->assertJsonPath('data.recruiter_comment', 'Solid on PHP, vague on testing.')
            ->assertJsonPath('data.reviewed_by', $recruiter->name);

        $this->assertNotNull($session->fresh()->reviewed_at);
        $this->assertSame($recruiter->id, $session->fresh()->reviewed_by);
        $this->assertSame('submitted', $application->fresh()->status->value === 'submitted' ? 'submitted' : 'changed');
        $this->putJson($url, ['comment' => str_repeat('a', 1001)])
            ->assertStatus(422)->assertJsonPath('errors.comment.0', 'The comment may not be greater than 1000 characters.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai_interview.reviewed', 'user_id' => $recruiter->id]);
        $this->assertDatabaseMissing('audit_logs', ['new_values' => '{"session_id":'.$session->id.',"comment":"Solid"}']);
    }

    public function test_only_finished_interviews_can_be_reviewed_and_only_by_the_recruiter_who_owns_them(): void
    {
        [$recruiter, $applicant, , $ready] = $this->readyInterview();

        $this->actingAs($recruiter, 'sanctum')->putJson('/api/interview-sessions/'.$ready->id.'/review', ['comment' => 'x'])
            ->assertStatus(409)->assertJsonPath('message', 'Only finished interviews can be reviewed.');

        [, , , $session] = $this->finished();
        $this->actingAs($this->recruiter(), 'sanctum')->putJson('/api/interview-sessions/'.$session->id.'/review', ['comment' => 'x'])->assertNotFound();
        $this->actingAs($applicant, 'sanctum')->putJson('/api/interview-sessions/'.$session->id.'/review', ['comment' => 'x'])->assertForbidden();
    }

    public function test_an_interview_that_was_left_can_be_read_and_reviewed_but_has_no_evaluation(): void
    {
        [$recruiter, $applicant, , $session] = $this->readyInterview();
        $first = $this->actingAs($applicant, 'sanctum')->postJson('/api/interview-sessions/'.$session->id.'/start')->json('question');
        $this->postJson('/api/interview-sessions/'.$session->id.'/answers', ['question_id' => $first['id'], 'answer' => $this->longAnswer()])->assertOk();
        $this->postJson('/api/interview-sessions/'.$session->id.'/abandon')->assertOk();

        $data = $this->actingAs($recruiter, 'sanctum')->getJson('/api/interview-sessions/'.$session->id)->assertOk()
            ->assertJsonPath('data.status', 'abandoned')
            ->assertJsonPath('data.evaluation', null)
            ->json('data');

        $this->assertCount(1, $data['answers']);
        $this->putJson('/api/interview-sessions/'.$session->id.'/review', ['comment' => 'Left early.'])->assertOk();
    }

    public function test_the_recruiter_of_another_job_cannot_see_the_interview_at_all(): void
    {
        [, , $application, $session] = $this->finished();

        $this->actingAs($this->recruiter(), 'sanctum')->getJson('/api/interview-sessions/'.$session->id)->assertNotFound();
        $this->getJson('/api/interview-sessions?application_id='.$application->id)->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->getJson('/api/interview-sessions/'.$session->id)->assertForbidden();
    }
}