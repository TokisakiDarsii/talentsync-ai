<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Resume extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['original_name', 'stored_path', 'mime', 'size', 'sha256'];

    // The storage path is internal. Files are only ever served through an authorised endpoint.
    protected $hidden = ['stored_path'];

    public function applicantProfile(): BelongsTo
    {
        return $this->belongsTo(ApplicantProfile::class);
    }

    public function extraction(): HasOne
    {
        return $this->hasOne(ResumeExtraction::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /** Applicants see their own resumes. Recruiters only see a resume that was used for an application to one of their jobs. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::Applicant => $query->whereHas('applicantProfile', fn (Builder $q) => $q->where('user_id', $user->id)),
            UserRole::Recruiter => $query->whereHas(
                'applications',
                fn (Builder $a) => $a->whereHas('jobPosting', fn (Builder $j) => $j->where('recruiter_id', $user->id)),
            ),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->applicantProfile?->user_id === $user->id;
    }

    /** True if any application (even a withdrawn or deleted one) still points at this resume. */
    public function isAttachedToApplication(): bool
    {
        return Application::withTrashed()->where('resume_id', $this->id)->exists();
    }
}