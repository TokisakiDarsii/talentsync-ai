<?php

namespace App\Models;

use App\Enums\EvaluationStatus;
use App\Enums\InterviewSessionStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InterviewSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'status', 'evaluation_status', 'technical_count', 'behavioral_count', 'generation_error',
        'started_at', 'submitted_at', 'recruiter_comment',
    ];

    protected function casts(): array
    {
        return [
            'status' => InterviewSessionStatus::class,
            'evaluation_status' => EvaluationStatus::class,
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(InterviewQuestion::class)->orderBy('position');
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(InterviewEvaluation::class);
    }

    /** Recruiters see the sessions of applications to their jobs. Applicants only see their own once the questions are ready. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::Recruiter => $query->whereHas('application.jobPosting', fn (Builder $q) => $q->where('recruiter_id', $user->id)),
            UserRole::Applicant => $query
                ->whereHas('application.applicantProfile', fn (Builder $q) => $q->where('user_id', $user->id))
                ->whereNotIn('status', [InterviewSessionStatus::Generating->value, InterviewSessionStatus::GenerationFailed->value]),
            default => $query->whereRaw('1 = 0'),
        };
    }
}