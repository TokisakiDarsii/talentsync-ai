<?php

namespace Tests\Feature\AiInterview;

use App\Enums\EvaluationStatus;
use App\Enums\InterviewSessionStatus;
use App\Events\AiInterviewAbandoned;
use App\Events\AiInterviewSubmitted;
use App\Models\InterviewAnswer;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\MakesAiInterviews;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

class CandidateFlowTest extends TestCase
{
    use MakesAiInterviews, MakesRecruitmentData, RefreshDatabase;

    private function url(InterviewSession $session, string $action): string
    {
        return '/api/interview-sessions/'.$session->id.'/'.$action;
    }

    /** @return array<string, mixed> the first question, after starting */
    private function start(User $applicant, InterviewSession $session): array
    {
        return $this->actingAs($applicant, 'sanctum')->postJson($this->url($session, 'start'))->assertOk()->json('question');
    }

    private function answer(User $applicant, InterviewSession $session, int $questionId, string $text)
    {
        return $this->actingAs($applicant, 'sanctum')->postJson($this->url($session, 'answers'), ['question_id' => $questionId, 'answer' => $text]);
    }

    public function test_starting_returns_the_first_question_and_marks_the_interview_in_progress(): void
    {
        [, $applicant, , $session] = $this->readyInterview();

        $response = $this->actingAs($applicant, 'sanctum')->postJson($this->url($session, 'start'))
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.answered_count', 0)
            ->assertJsonPath('question.kind', 'technical')
            ->assertJsonPath('question.competency', 'PHP');

        $this->assertSame($session->questions()->first()->id, $response->json('question.id'));
        $this->assertNotNull($session->fresh()->started_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai_interview.started', 'user_id' => $applicant->id]);
    }

    public function test_an_interview_can_only_be_started_once(): void
    {
        [, $applicant, , $session] = $this->readyInterview();
        $this->start($applicant, $session);

        $this->postJson($this->url($session, 'start'))
            ->assertStatus(409)->assertJsonPath('message', 'This interview has already been started and cannot be resumed.');
    }

    public function test_an_interview_that_is_not_ready_or_not_yours_cannot_be_started(): void
    {
        [$recruiter, $applicant, , $session] = $this->readyInterview();

        $this->actingAs($this->applicantWithResume()[0], 'sanctum')->postJson($this->url($session, 'start'))->assertNotFound();
        $this->actingAs($recruiter, 'sanctum')->postJson($this->url($session, 'start'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'sanctum')->postJson($this->url($session, 'start'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson($this->url($session, 'start'))->assertUnauthorized();

        $session->forceFill(['status' => InterviewSessionStatus::Submitted])->save();
        $this->actingAs($applicant, 'sanctum')->postJson($this->url($session, 'start'))
            ->assertStatus(409)->assertJsonPath('message', 'This interview is not available to start.');
    }

    public function test_good_answers_lead_straight_to_the_next_question_and_then_to_done(): void
    {
        [, $applicant, , $session] = $this->readyInterview();
        $question = $this->start($applicant, $session);

        $one = $this->answer($applicant, $session, $question['id'], $this->longAnswer())->assertOk()
            ->assertJsonPath('data.done', false)->assertJsonPath('data.answered_count', 1);
        $two = $this->answer($applicant, $session, $one->json('data.question.id'), $this->longAnswer())->assertOk()->assertJsonPath('data.done', false);
        $three = $this->answer($applicant, $session, $two->json('data.question.id'), $this->longAnswer())->assertOk()
            ->assertJsonPath('data.done', true)->assertJsonPath('data.question', null)->assertJsonPath('data.answered_count', 3);

        $this->assertSame(3, $session->questions()->count(), 'no follow-ups for thorough answers');
        $this->assertSame('behavioral', $session->questions()->get()[2]->kind->value);
        $this->assertNotNull($three->json('data'));
    }

    public function test_a_short_answer_earns_one_follow_up_right_after_its_question(): void
    {
        [$recruiter, $applicant, , $session] = $this->readyInterview(2, 1);
        $first = $this->start($applicant, $session);

        $reply = $this->answer($applicant, $session, $first['id'], 'I used it a bit.')->assertOk();
        $follow = $reply->json('data.question');

        $this->assertSame('follow_up', $follow['kind']);
        $this->assertSame($first['id'], $follow['parent_id']);
        $this->assertSame('PHP', $follow['competency']);
        $this->assertStringContainsString('specific example of PHP', $follow['text']);
        $this->assertSame(['technical', 'follow_up', 'technical', 'behavioral'], $session->questions()->get()->pluck('kind')->map->value->all());
        $this->assertSame([1, 2, 3, 4], $session->questions()->pluck('position')->all());

        // The follow-up itself never earns another follow-up, however short the answer.
        $next = $this->answer($applicant, $session, $follow['id'], 'Yes.')->assertOk()->json('data.question');
        $this->assertSame('technical', $next['kind']);
        $this->assertSame(4, $session->questions()->count());

        // The recruiter's count of questions only counts the original ones.
        $this->actingAs($recruiter, 'sanctum')->getJson('/api/interview-sessions/'.$session->id)->assertJsonPath('data.question_count', 3);
    }

    public function test_at_most_two_follow_ups_are_asked_in_one_interview(): void
    {
        [, $applicant, , $session] = $this->readyInterview(3, 0);
        $question = $this->start($applicant, $session);

        foreach (range(1, 6) as $_) {
            $reply = $this->answer($applicant, $session, $question['id'], 'Short.')->assertOk();
            if ($reply->json('data.done')) {
                break;
            }
            $question = $reply->json('data.question');
        }

        $this->assertSame(2, $session->questions()->where('kind', 'follow_up')->count());
        $this->assertSame(5, $session->questions()->count());
    }

    public function test_the_answer_must_be_for_the_current_question_and_valid(): void
    {
        [, $applicant, , $session] = $this->readyInterview();
        $first = $this->start($applicant, $session);
        $second = $session->questions()->get()[1];

        $this->answer($applicant, $session, $second->id, $this->longAnswer())->assertStatus(409)->assertJsonPath('message', 'That is not the current question.');
        $this->answer($applicant, $session, 999999, $this->longAnswer())->assertStatus(409);
        $this->answer($applicant, $session, $first['id'], '')->assertStatus(422)->assertJsonPath('errors.answer.0', 'Write an answer before continuing.');
        $this->answer($applicant, $session, $first['id'], "   \n  ")->assertStatus(422)->assertJsonPath('errors.answer.0', 'Write an answer before continuing.');
        $this->answer($applicant, $session, $first['id'], str_repeat('a', 2001))->assertStatus(422)->assertJsonPath('errors.answer.0', 'Answers can be at most 2000 characters.');
        $this->assertSame(0, InterviewAnswer::query()->count());
    }

    public function test_an_answer_cannot_be_given_twice_or_changed(): void
    {
        [, $applicant, , $session] = $this->readyInterview();
        $first = $this->start($applicant, $session);
        $this->answer($applicant, $session, $first['id'], $this->longAnswer())->assertOk();

        $this->answer($applicant, $session, $first['id'], 'I would like to change my answer.')
            ->assertStatus(409)->assertJsonPath('message', 'That is not the current question.');
        $this->assertSame($this->longAnswer(), InterviewAnswer::query()->firstOrFail()->answer);
    }

    public function test_nothing_can_be_answered_before_starting_or_by_someone_else(): void
    {
        [$recruiter, $applicant, , $session] = $this->readyInterview();
        $questionId = $session->questions()->firstOrFail()->id;

        $this->answer($applicant, $session, $questionId, $this->longAnswer())
            ->assertStatus(409)->assertJsonPath('message', 'This interview is not in progress.');

        $this->start($applicant, $session);
        $this->answer($this->applicantWithResume()[0], $session, $questionId, $this->longAnswer())->assertNotFound();
        $this->actingAs($recruiter, 'sanctum')->postJson($this->url($session, 'answers'), ['question_id' => $questionId, 'answer' => 'x'])->assertForbidden();
    }

    public function test_the_interview_cannot_be_submitted_with_questions_left(): void
    {
        [, $applicant, , $session] = $this->readyInterview();
        $first = $this->start($applicant, $session);
        $this->answer($applicant, $session, $first['id'], $this->longAnswer())->assertOk();

        $this->postJson($this->url($session, 'submit'))->assertStatus(409)->assertJsonPath('message', 'Answer every question before submitting.');
        $this->assertSame(InterviewSessionStatus::InProgress, $session->fresh()->status);
    }

    public function test_submitting_finishes_the_interview_and_the_applicant_sees_no_evaluation(): void
    {
        Event::fake([AiInterviewSubmitted::class]);
        [, $applicant, , $session] = $this->readyInterview(1, 0);
        $first = $this->start($applicant, $session);
        $this->answer($applicant, $session, $first['id'], $this->longAnswer())->assertOk()->assertJsonPath('data.done', true);

        $response = $this->postJson($this->url($session, 'submit'))
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.answered_count', 1)
            ->assertJsonMissingPath('data.evaluation')
            ->assertJsonMissingPath('data.evaluation_status');

        $this->assertStringNotContainsString('disclaimer', $response->getContent());
        $this->assertNotNull($session->fresh()->submitted_at);
        $this->assertSame(EvaluationStatus::Failed, $session->fresh()->evaluation_status, 'the AI is off in tests, so the evaluation cannot run');
        Event::assertDispatched(AiInterviewSubmitted::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai_interview.submitted', 'user_id' => $applicant->id]);

        $this->postJson($this->url($session, 'submit'))->assertStatus(409);
        $this->answer($applicant, $session, $first['id'], 'More')->assertStatus(409);
    }

    public function test_leaving_ends_the_interview_for_good_and_keeps_the_answers_given(): void
    {
        Event::fake([AiInterviewAbandoned::class]);
        [, $applicant, , $session] = $this->readyInterview();
        $first = $this->start($applicant, $session);
        $this->answer($applicant, $session, $first['id'], $this->longAnswer())->assertOk();

        $this->postJson($this->url($session, 'abandon'))->assertOk()->assertJsonPath('data.status', 'abandoned')->assertJsonPath('data.answered_count', 1);
        $this->postJson($this->url($session, 'abandon'))->assertOk()->assertJsonPath('data.status', 'abandoned');

        Event::assertDispatchedTimes(AiInterviewAbandoned::class, 1);
        $this->assertSame(1, InterviewAnswer::query()->count());
        $this->postJson($this->url($session, 'start'))->assertStatus(409);
        $this->answer($applicant, $session, $session->questions()->get()[1]->id, $this->longAnswer())->assertStatus(409);
        $this->postJson($this->url($session, 'submit'))->assertStatus(409);
    }

    public function test_abandoning_an_interview_that_never_started_changes_nothing(): void
    {
        [, $applicant, , $session] = $this->readyInterview();

        $this->actingAs($applicant, 'sanctum')->postJson($this->url($session, 'abandon'))->assertOk()->assertJsonPath('data.status', 'ready');
        $this->postJson($this->url($session, 'start'))->assertOk();
    }

    public function test_an_interview_left_open_is_ended_by_the_cleanup_command(): void
    {
        [, $applicant, , $stale] = $this->readyInterview();
        $this->start($applicant, $stale);
        InterviewSession::query()->whereKey($stale->id)->update(['started_at' => now()->subHours(3)]);

        [, $otherApplicant, , $fresh] = $this->readyInterview();
        $this->start($otherApplicant, $fresh);

        $this->artisan('interviews:abandon-stale')->assertSuccessful();

        $this->assertSame(InterviewSessionStatus::Abandoned, $stale->fresh()->status);
        $this->assertSame(InterviewSessionStatus::InProgress, $fresh->fresh()->status);
    }
}