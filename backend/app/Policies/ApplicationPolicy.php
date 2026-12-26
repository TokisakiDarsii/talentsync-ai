<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ApplicationPolicy
{
    public function view(User $user, Application $application): bool
    {
        if ($user->isApplicant()) {
            return $application->applicantProfile?->user_id === $user->id;
        }

        return $user->isRecruiter() && $application->jobPosting?->recruiter_id === $user->id;
    }

    public function create(User $user): Response
    {
        if (! $user->isApplicant()) {
            return Response::deny('This action is unauthorized.');
        }

        return $user->hasVerifiedEmail()
            ? Response::allow()
            : Response::deny('Verify your email address before applying.');
    }

    public function updateStatus(User $user, Application $application): bool
    {
        return $user->isRecruiter() && $application->jobPosting?->recruiter_id === $user->id;
    }

    public function viewNotes(User $user, Application $application): bool
    {
        return $this->updateStatus($user, $application);
    }

    public function addNote(User $user, Application $application): bool
    {
        return $this->updateStatus($user, $application);
    }

    /** Running and overriding the candidate analysis: the recruiter who owns the job. */
    public function analyse(User $user, Application $application): bool
    {
        return $this->updateStatus($user, $application);
    }

    public function withdraw(User $user, Application $application): bool
    {
        return $user->isApplicant() && $application->applicantProfile?->user_id === $user->id;
    }
}