<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Application extends Model
{
    use HasFactory, SoftDeletes;

    // Status changes go through the controller, which also writes the history row, never through mass assignment.
    protected $fillable = ['cover_letter'];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'status_changed_at' => 'datetime',
            'extraction_snapshot' => 'array',
        ];
    }

    // A deleted job or resume must not hide an application that already exists.
    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class)->withTrashed();
    }

    public function applicantProfile(): BelongsTo
    {
        return $this->belongsTo(ApplicantProfile::class);
    }

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class)->withTrashed();
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class)->orderBy('id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(RecruiterNote::class)->orderBy('id');
    }

    public function interviewSchedules(): HasMany
    {
        return $this->hasMany(InterviewSchedule::class);
    }

    public function matchScore(): HasOne
    {
        return $this->hasOne(CandidateMatchScore::class);
    }

    public function interviewSession(): HasOne
    {
        return $this->hasOne(InterviewSession::class);
    }

    /** Applicants see their own applications, recruiters the applications to their jobs, nobody else anything. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::Applicant => $query->whereHas('applicantProfile', fn (Builder $q) => $q->where('user_id', $user->id)),
            UserRole::Recruiter => $query->whereHas('jobPosting', fn (Builder $q) => $q->where('recruiter_id', $user->id)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** @return list<ApplicationStatus> */
    public function allowedNextStatuses(): array
    {
        return $this->status->next();
    }

    public function canBeWithdrawn(): bool
    {
        return $this->status->canBeWithdrawn();
    }
}