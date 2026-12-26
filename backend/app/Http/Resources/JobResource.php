<?php

namespace App\Http\Resources;

use App\Enums\SkillType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\JobPosting */
class JobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isApplicant = $request->user()?->isApplicant() ?? false;
        $skills = $this->skills;
        $names = fn (SkillType $type) => $skills->filter(fn ($s) => $s->type === $type)->pluck('name')->values()->all();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'category_id' => $this->category_id,
            'category' => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name] : null,
            'description' => $this->description,
            'required_skills' => $names(SkillType::Required),
            'preferred_skills' => $names(SkillType::Preferred),
            'education_level' => $this->education_level->value,
            'min_experience_years' => $this->min_experience_years,
            'employment_type' => $this->employment_type->value,
            'location' => $this->location,
            'deadline' => $this->deadline->format('Y-m-d'),
            'positions' => $this->positions,
            'status' => $this->status->value,
            // How many people applied is for staff only.
            'applications_count' => $this->when(! $isApplicant, fn () => (int) ($this->applications_count ?? 0)),
            'has_applied' => (bool) ($this->has_applied ?? false),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}