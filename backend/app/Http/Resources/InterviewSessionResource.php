<?php

namespace App\Http\Resources;

use App\Enums\EvaluationStatus;
use App\Enums\QuestionKind;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\InterviewSession */
class InterviewSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $job = $this->application->jobPosting;
        $questions = $this->questions;
        $questionCount = $questions->filter(fn ($q) => $q->kind !== QuestionKind::FollowUp)->count();

        // Applicants get the bare minimum. They only ever see the question they are on, through the interview endpoints.
        if (! ($request->user()?->isRecruiter() ?? false)) {
            return [
                'id' => $this->id,
                'application_id' => $this->application_id,
                'job' => ['title' => $job->title],
                'status' => $this->status->value,
                'question_count' => $questionCount,
                'answered_count' => $questions->filter(fn ($q) => $q->answer !== null)->count(),
            ];
        }

        $evaluation = $this->evaluation_status === EvaluationStatus::Completed ? $this->evaluation : null;

        return [
            'id' => $this->id,
            'application_id' => $this->application_id,
            'applicant' => ['name' => $this->application->applicantProfile->user->name],
            'job' => ['title' => $job->title],
            'status' => $this->status->value,
            'created_at' => $this->created_at->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'question_count' => $questionCount,
            'questions' => $questions->map(fn ($q) => [
                'id' => $q->id,
                'kind' => $q->kind->value,
                'competency' => $q->competency,
                'text' => $q->text,
                'parent_id' => $q->parent_question_id,
            ])->values()->all(),
            'answers' => $questions->filter(fn ($q) => $q->answer !== null)->map(fn ($q) => [
                'question_id' => $q->id,
                'answer' => $q->answer->answer,
                'answered_at' => $q->answer->answered_at->toIso8601String(),
            ])->values()->all(),
            'evaluation_status' => $this->evaluation_status->value,
            'evaluation' => $evaluation === null ? null : [
                'generated_at' => $evaluation->generated_at?->toIso8601String(),
                'model' => $evaluation->model,
                'criteria' => $evaluation->criteria ?? [],
                'overall' => $evaluation->overall,
                'answers' => $evaluation->answers ?? [],
                'strengths' => $evaluation->strengths ?? [],
                'concerns' => $evaluation->concerns ?? [],
                'suggestions' => $evaluation->suggestions ?? [],
                'disclaimer' => $evaluation->disclaimer,
            ],
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewed_by' => $this->reviewer?->name,
            'recruiter_comment' => $this->recruiter_comment ?? '',
        ];
    }
}