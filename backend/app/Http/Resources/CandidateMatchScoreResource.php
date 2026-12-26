<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CandidateMatchScore */
class CandidateMatchScoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status?->value,
            'overall' => $this->overall,
            'level' => $this->level?->value,
            'criteria' => $this->criteria ?? [],
            'matching_skills' => $this->matching_skills ?? [],
            'missing_skills' => $this->missing_skills ?? [],
            'preferred_matching' => $this->preferred_matching ?? [],
            'preferred_missing' => $this->preferred_missing ?? [],
            'analysis' => $this->analysis ?? [],
            'explanation' => $this->explanation,
            'weights' => $this->weights ?? [],
            'model' => $this->model,
            'generated_at' => $this->generated_at?->toIso8601String(),
        ];
    }
}
