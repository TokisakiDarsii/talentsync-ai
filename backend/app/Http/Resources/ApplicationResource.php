<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Application */
class ApplicationResource extends JsonResource
{
    private const EMPTY_EXTRACTION = [
        'full_name' => '', 'email' => '', 'phone' => '', 'location' => '', 'summary' => '',
        'skills' => [], 'education' => [], 'experience' => [], 'certifications' => [], 'keywords' => [],
    ];

    public function __construct($resource, private readonly bool $detail = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isRecruiter = $viewer?->isRecruiter() ?? false;
        $isApplicant = $viewer?->isApplicant() ?? false;
        $job = $this->jobPosting;

        $data = [
            'id' => $this->id,
            'job_id' => $this->job_posting_id,
            'job' => [
                'id' => $job->id,
                'title' => $job->title,
                'location' => $job->location,
                'employment_type' => $job->employment_type->value,
            ],
            'status' => $this->status->value,
            'cover_letter' => $this->cover_letter,
            'resume' => ['id' => $this->resume->id, 'original_name' => $this->resume->original_name],
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
            'can_withdraw' => $isApplicant && $this->status->canBeWithdrawn(),
            'allowed_next_statuses' => $isRecruiter ? array_map(fn ($s) => $s->value, $this->status->next()) : [],
        ];

        if ($isRecruiter) {
            $user = $this->applicantProfile->user;
            $data['applicant'] = ['name' => $user->name, 'email' => $user->email];
        }

        if ($this->detail) {
            $data['history'] = $this->statusHistories->map(fn ($h) => [
                'id' => $h->id,
                'from_status' => $h->from_status?->value,
                'to_status' => $h->to_status->value,
                'changed_by' => [
                    'name' => $h->changedBy?->name ?? 'Former user',
                    'role' => $h->changedBy?->role->value,
                ],
                'remarks' => $h->remarks,
                'created_at' => $h->created_at->toIso8601String(),
            ])->values()->all();

            // Recruiter-only: private notes and the resume details as they were when the person applied.
            if ($isRecruiter) {
                $data['notes'] = $this->notes->map(fn ($n) => NoteResource::make($n)->resolve($request))->values()->all();
                $data['extraction'] = array_merge(self::EMPTY_EXTRACTION, ['verified' => false], $this->extraction_snapshot ?? []);
            }
        }

        return $data;
    }
}