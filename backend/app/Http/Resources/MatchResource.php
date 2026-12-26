<?php

namespace App\Http\Resources;

use App\Enums\TaskStatus;
use App\Services\Matching\MatchSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CandidateMatchScore */
class MatchResource extends JsonResource
{
    public const DISCLAIMER = 'Scores are calculated from job-related criteria only (skills, experience, education). They support your decision and never decide anything. Review the application yourself.';

    public function toArray(Request $request): array
    {
        return [
            'application_id' => $this->application_id,
            'status' => $this->status->value,
            'error' => $this->status === TaskStatus::Failed ? ($this->error ?? 'The analysis could not be completed.') : null,
            'overall' => $this->overall,
            'level' => $this->level?->value,
            'criteria' => $this->criteria ?? [],
            'matching_skills' => $this->matching_skills ?? [],
            'missing_skills' => $this->missing_skills ?? [],
            'preferred_matching' => $this->preferred_matching ?? [],
            'preferred_missing' => $this->preferred_missing ?? [],
            'analysis' => array_merge(['summary' => '', 'strengths' => [], 'review_points' => []], $this->analysis ?? []),
            'explanation' => $this->explanation ?? '',
            'weights' => $this->weights ?? MatchSettings::weights(),
            'thresholds' => MatchSettings::thresholds(),
            'disclaimer' => self::DISCLAIMER,
            'model' => $this->model,
            'generated_at' => $this->generated_at?->toIso8601String(),
            'override' => $this->override_level === null ? null : [
                'level' => $this->override_level->value,
                'reason' => $this->override_reason,
                'by' => $this->overriddenBy?->name ?? 'Former user',
                'at' => $this->overridden_at?->toIso8601String(),
            ],
        ];
    }
}