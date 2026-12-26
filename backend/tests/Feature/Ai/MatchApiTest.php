<?php

namespace Tests\Feature\Ai;

use App\Enums\ApplicationStatus;
use App\Enums\TaskStatus;
use App\Models\Application;
use App\Models\CandidateMatchScore;
use App\Models\User;
use App\Services\Matching\MatchNarrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesRecruitmentData;
use Tests\TestCase;

// The test queue runs jobs immediately, so a run is already finished when the response comes back.
class MatchApiTest extends TestCase
{
    use MakesRecruitmentData, RefreshDatabase;

    /** @return array<string, mixed> */
    private function snapshot(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Zelda Zebra',
            'email' => 'zelda@example.com',
            'phone' => '+63 917 555 1212',
            'location' => 'Cebu',
            'summary' => 'Looking for flexible hours.',
            'skills' => ['React', 'JavaScript', 'CSS'],
            'keywords' => [],
            'certifications' => [],
            'education' => [[
                'institution' => 'CIT',
                'degree' => "Bachelor's degree",
                'field' => 'Computer Science',
                'year' => '2020',
            ]],
            'experience' => [[
                'company' => 'Zebra Labs',
                'title' => 'Frontend Developer',
                'period' => '2021 - 2024',
                'description' => 'Built dashboards',
            ]],
            'verified' => true,
            'confidence' => 0.9,
        ], $overrides);
    }

    /** @return array{0: User, 1: \App\Models\JobPosting, 2: Application} */
    private function scene(array $snapshot = []): array
    {
        $recruiter = $this->recruiter();

        $job = $this->openJob(
            $recruiter,
            [
                'education_level' => 'bachelor',
                'min_experience_years' => 2,
            ],
            ['React', 'JavaScript', 'Tailwind CSS'],
            ['TypeScript']
        );

        $application = $this->applicationFor($job);

        $application->forceFill([
            'extraction_snapshot' => $this->snapshot($snapshot),
        ])->save();

        return [$recruiter, $job, $application];
    }

    private function runMatchingAnalysis(User $user, Application $application)
    {
        $token = $user->createToken('match-api-test')->plainTextToken;

        return $this->withToken($token)
            ->postJson('/api/ai/candidate-matching', [
                'application_id' => $application->id,
            ]);
    }

    public function test_a_recruiter_runs_the_analysis_and_gets_a_transparent_result(): void
    {
        [$recruiter, , $application] = $this->scene();

        $response = $this->runMatchingAnalysis($recruiter, $application);

        $response->assertAccepted()
            ->assertJsonPath('data.application_id', $application->id);

        $this->actingAs($recruiter, 'sanctum')
            ->getJson("/api/applications/{$application->id}/match")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.overall', 70)
            ->assertJsonPath('data.level', 'partial')
            ->assertJsonPath('data.matching_skills', ['JavaScript', 'React'])
            ->assertJsonPath('data.missing_skills', ['Tailwind CSS'])
            ->assertJsonPath('data.preferred_missing', ['TypeScript'])
            ->assertJsonPath('data.criteria.0.key', 'required_skills')
            ->assertJsonPath('data.criteria.0.weight', 45)
            ->assertJsonPath('data.weights.education', 15)
            ->assertJsonPath('data.thresholds.strong', 75)
            ->assertJsonPath('data.override', null)
            ->assertJsonStructure([
                'data' => [
                    'analysis' => ['summary', 'strengths', 'review_points'],
                    'explanation',
                    'disclaimer',
                    'model',
                    'generated_at',
                ],
            ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'match.run',
            'user_id' => $recruiter->id,
        ]);
    }

    public function test_it_works_without_the_ai_and_says_so(): void
    {
        [$recruiter, , $application] = $this->scene();

        $this->runMatchingAnalysis($recruiter, $application)
            ->assertAccepted();

        $response = $this->actingAs($recruiter, 'sanctum')
            ->getJson("/api/applications/{$application->id}/match");

        $response->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.model', 'rules-v1')
            ->assertJsonPath('data.overall', 70);

        $this->assertContains(
            MatchNarrator::FALLBACK_NOTE,
            $response->json('data.analysis.review_points')
        );

        $this->assertDatabaseHas('candidate_match_scores', [
            'application_id' => $application->id,
            'status' => TaskStatus::Completed->value,
            'model' => 'rules-v1',
        ]);
    }

    public function test_the_ai_text_is_used_when_it_checks_out_but_never_changes_the_score(): void
    {
        $this->enableAi();

        Http::fake([
            '*/api/chat' => Http::response($this->ollamaAnswer([
                'summary' => 'The resume lists React and JavaScript experience that is relevant to this role.',
                'explanation' => 'Two of the three required skills were found: React and JavaScript. Tailwind CSS was not found. Experience and education meet the requirements.',
            ])),
        ]);

        [$recruiter, , $application] = $this->scene();

        $this->runMatchingAnalysis($recruiter, $application)
            ->assertAccepted();

        $this->actingAs($recruiter, 'sanctum')
            ->getJson("/api/applications/{$application->id}/match")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.overall', 70)
            ->assertJsonPath('data.model', 'qwen2.5:3b')
            ->assertJsonPath('data.analysis.summary', 'The resume lists React and JavaScript experience that is relevant to this role.');

        Http::assertSent(fn ($request) =>
            str_contains(json_encode($request->data()), 'Tailwind CSS')
        );

        Http::assertNotSent(fn ($request) =>
            str_contains(json_encode($request->data()), 'zelda@example.com')
        );
    }

    public function test_an_applicant_cannot_run_candidate_matching(): void
    {
        [, , $application] = $this->scene();
        $applicant = $application->applicantProfile->user;

        $this->runMatchingAnalysis($applicant, $application)
            ->assertForbidden();

        $this->assertDatabaseMissing('candidate_match_scores', [
            'application_id' => $application->id,
        ]);
    }

    public function test_a_recent_pending_analysis_cannot_be_started_again(): void
    {
        [$recruiter, , $application] = $this->scene();

        CandidateMatchScore::factory()->create([
            'application_id' => $application->id,
            'status' => TaskStatus::Pending,
        ]);

        $this->runMatchingAnalysis($recruiter, $application)
            ->assertStatus(409)
            ->assertSee('The analysis is already running.');
    }

    public function test_a_recruiter_can_set_and_clear_a_manual_assessment_override(): void
    {
        [$recruiter, , $application] = $this->scene();

        $this->runMatchingAnalysis($recruiter, $application)
            ->assertAccepted();

        $this->actingAs($recruiter, 'sanctum')
            ->putJson("/api/applications/{$application->id}/match/override", [
                'level' => 'weak',
                'reason' => 'The recruiter identified concerns after reviewing the resume.',
            ])
            ->assertOk()
            ->assertJsonPath('data.override.level', 'weak')
            ->assertJsonPath('data.override.reason', 'The recruiter identified concerns after reviewing the resume.')
            ->assertJsonPath('data.override.by', $recruiter->name);

        $this->assertDatabaseHas('candidate_match_scores', [
            'application_id' => $application->id,
            'override_level' => 'weak',
            'overridden_by' => $recruiter->id,
        ]);

        $this->actingAs($recruiter, 'sanctum')
            ->deleteJson("/api/applications/{$application->id}/match/override")
            ->assertOk()
            ->assertJsonPath('data.override', null);

        $this->assertDatabaseHas('candidate_match_scores', [
            'application_id' => $application->id,
            'override_level' => null,
            'override_reason' => null,
            'overridden_by' => null,
        ]);
    }

    public function test_job_ranking_returns_applications_and_their_match_results(): void
    {
        [$recruiter, $job, $application] = $this->scene();

        $this->runMatchingAnalysis($recruiter, $application)
            ->assertAccepted();

        $this->actingAs($recruiter, 'sanctum')
            ->getJson("/api/jobs/{$job->id}/ranking")
            ->assertOk()
            ->assertJsonPath('data.job.id', $job->id)
            ->assertJsonPath('data.job.title', $job->title)
            ->assertJsonPath('data.rows.0.application_id', $application->id)
            ->assertJsonPath('data.rows.0.match.status', 'completed')
            ->assertJsonPath('data.rows.0.match.overall', 70);
    }

    public function test_an_application_without_resume_details_is_marked_as_failed(): void
    {
        [$recruiter, , $application] = $this->scene();

        $application->forceFill(['extraction_snapshot' => null])->save();

        $this->runMatchingAnalysis($recruiter, $application)
            ->assertAccepted();

        $this->actingAs($recruiter, 'sanctum')
            ->getJson("/api/applications/{$application->id}/match")
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'The resume details are missing, so there is nothing to analyse.');
    }
}