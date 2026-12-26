<?php

namespace Tests\Concerns;

use App\Models\Application;
use App\Models\InterviewSession;
use App\Models\User;

trait MakesAiInterviews
{
    /**
     * An application with a ready AI interview (the AI is off, so the questions come from the job-based templates).
     *
     * @return array{0: User, 1: User, 2: Application, 3: InterviewSession}  recruiter, applicant, application, session
     */
    protected function readyInterview(int $technical = 2, int $behavioral = 1, array $applicantAttributes = []): array
    {
        $recruiter = $this->recruiter();
        $job = $this->openJob($recruiter, ['title' => 'Backend Developer'], ['PHP', 'Laravel'], []);
        $applicant = $this->applicantWithResume(true, $applicantAttributes);
        $application = $this->applicationFor($job, $applicant);

        $id = $this->actingAs($recruiter, 'sanctum')->postJson('/api/ai/interview/generate', [
            'application_id' => $application->id,
            'technical_count' => $technical,
            'behavioral_count' => $behavioral,
        ])->assertStatus(202)->json('data.id');

        return [$recruiter, $applicant[0], $application, InterviewSession::query()->findOrFail($id)];
    }

    protected function longAnswer(): string
    {
        return 'I designed the service, wrote the tests first, and measured the results after release, '
            .'then fixed the slow queries we found together with the rest of the team over the next two weeks.';
    }
}