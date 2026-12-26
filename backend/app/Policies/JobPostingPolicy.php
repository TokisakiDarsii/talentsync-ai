<?php

namespace App\Policies;

use App\Models\JobPosting;
use App\Models\User;

class JobPostingPolicy
{
    public function view(User $user, JobPosting $job): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isRecruiter() ? $job->recruiter_id === $user->id : $job->isOpen();
    }

    public function create(User $user): bool
    {
        return $user->isRecruiter();
    }

    public function update(User $user, JobPosting $job): bool
    {
        return $user->isRecruiter() && $job->recruiter_id === $user->id;
    }

    public function publish(User $user, JobPosting $job): bool
    {
        return $this->update($user, $job);
    }

    public function delete(User $user, JobPosting $job): bool
    {
        return $this->update($user, $job);
    }
}