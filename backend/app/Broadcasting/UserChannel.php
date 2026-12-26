<?php

namespace App\Broadcasting;

use App\Models\User;

class UserChannel
{
    /** Everybody has one private channel for their notifications, and only they may listen to it. */
    public function join(User $user, $id): bool
    {
        return (int) $user->id === (int) $id;
    }
}