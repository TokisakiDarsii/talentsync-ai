<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\InterviewSchedule */
class InterviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $application = $this->application;
        $data = [
            'id' => $this->id,
            'application_id' => $this->application_id,
            'job' => ['id' => $application->jobPosting->id, 'title' => $application->jobPosting->title],
            'start' => $this->starts_at->format('Y-m-d\TH:i'),
            'end' => $this->ends_at->format('Y-m-d\TH:i'),
            'type' => $this->type->value,
            'instructions' => $this->instructions,
            'status' => $this->status->value,
            'cancel_reason' => $this->cancel_reason,
            'created_at' => $this->created_at->toIso8601String(),
        ];

        // Whether somebody attended is the recruiter's record. Applicants never receive it.
        if ($request->user()?->isRecruiter()) {
            $user = $application->applicantProfile->user;
            $data['applicant'] = ['name' => $user->name, 'email' => $user->email];
            $data['attendance'] = $this->attendance->value;
        }

        return $data;
    }
}