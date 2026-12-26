<?php

namespace App\Policies;

use App\Models\Resume;
use App\Models\User;

class ResumePolicy
{
    public function create(User $user): bool
    {
        return $user->isApplicant();
    }

    /** The owner, or a recruiter who received an application with this resume. */
    public function view(User $user, Resume $resume): bool
    {
        if ($user->isApplicant()) {
            return $resume->isOwnedBy($user);
        }

        return $user->isRecruiter()
            && $resume->applications()->whereHas('jobPosting', fn ($q) => $q->where('recruiter_id', $user->id))->exists();
    }

    /** Edit, re-parse and delete: the owner only. */
    public function manage(User $user, Resume $resume): bool
    {
        return $user->isApplicant() && $resume->isOwnedBy($user);
    }
}