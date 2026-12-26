<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class SessionManager
{
    public function endAll(User $user): void
    {
        $this->forgetSessions($user->id);
        $user->tokens()->delete();
    }

    /** Signs the user out everywhere except the session that is making the request. */
    public function endOthers(User $user, ?string $currentSessionId): void
    {
        $this->forgetSessions($user->id, $currentSessionId);
    }

    private function forgetSessions(int $userId, ?string $except = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $userId)
            ->when($except, fn ($query) => $query->where('id', '!=', $except))
            ->delete();
    }
}