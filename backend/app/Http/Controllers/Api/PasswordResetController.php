<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SessionManager;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function sendLink(ForgotPasswordRequest $request, AuditLogger $audit): JsonResponse
    {
        $email = $request->validated('email');

        $status = rescue(fn () => Password::sendResetLink(['email' => $email]), Password::INVALID_USER, report: true);
        $audit->record('auth.password_reset_requested', null, null, [], ['email' => $email, 'status' => $status]);

        // The same answer whether or not the address is registered.
        return response()->json(['message' => 'If that email is registered, a reset link has been sent.']);
    }

    public function reset(ResetPasswordRequest $request, AuditLogger $audit, SessionManager $sessions): JsonResponse
    {
        $status = Password::reset(
            $request->safe()->only(['email', 'password', 'password_confirmation', 'token']),
            function (User $user, string $password) use ($audit, $sessions) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $sessions->endAll($user);
                $audit->record('auth.password_reset', $user, $user);
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => ['This password reset link is invalid or has expired.']]);
        }

        return response()->json(['message' => 'Your password has been reset.']);
    }
}