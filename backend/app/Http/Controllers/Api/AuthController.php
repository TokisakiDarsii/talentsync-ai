<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, AuditLogger $audit): JsonResponse
    {
        $this->requireSession($request);

        $user = new User($request->safe()->only(['name', 'email', 'password']));
        $user->forceFill(['role' => UserRole::Applicant, 'is_active' => true])->save();
        $user->applicantProfile()->create([]);

        // A mail problem must never block registration.
        rescue(fn () => $user->sendEmailVerificationNotification(), report: true);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        $audit->record('auth.register', $user, $user);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request, AuditLogger $audit): JsonResponse
    {
        $this->requireSession($request);

        $email = $request->normalizedEmail();
        $emailKey = 'login:'.$email.'|'.$request->ip();
        $ipKey = 'login-ip:'.$request->ip();
        $max = (int) config('recruitai.login.max_attempts');
        $ipMax = (int) config('recruitai.login.ip_max_attempts');
        $decay = (int) config('recruitai.login.decay_seconds');

        if (RateLimiter::tooManyAttempts($emailKey, $max) || RateLimiter::tooManyAttempts($ipKey, $ipMax)) {
            return $this->lockedOut($emailKey, $ipKey);
        }

        $user = User::query()->where('email', $email)->first();

        // Always verify against a hash, even for unknown emails, so timing does not reveal which emails exist.
        $passwordOk = Hash::check((string) $request->input('password'), $user?->password ?? $this->dummyHash());

        if ($user === null || ! $passwordOk) {
            RateLimiter::hit($emailKey, $decay);
            RateLimiter::hit($ipKey, $decay);
            $audit->record('auth.login_failed', $user, null, [], ['email' => $email]);

            if (RateLimiter::tooManyAttempts($emailKey, $max)) {
                return $this->lockedOut($emailKey, $ipKey, $audit, $email);
            }

            return response()->json([
                'message' => 'The provided credentials are incorrect.',
                'errors' => ['email' => ['These credentials do not match our records.']],
            ], 422);
        }

        if (! $user->is_active) {
            $audit->record('auth.login_blocked', $user, $user, [], ['reason' => 'deactivated']);

            return response()->json(['message' => 'Your account has been deactivated. Contact an administrator.'], 403);
        }

        RateLimiter::clear($emailKey);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        $audit->record('auth.login', $user, $user);

        return (new UserResource($user))->response();
    }

    public function logout(Request $request, AuditLogger $audit): Response
    {
        $audit->record('auth.logout', $request->user());

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    // The cookie session only exists for requests that come from the web application's own domain.
    private function requireSession(Request $request): void
    {
        abort_unless($request->hasSession(), 400, 'Sign in from the web application.');
    }

    private function lockedOut(string $emailKey, string $ipKey, ?AuditLogger $audit = null, string $email = ''): JsonResponse
    {
        $seconds = max(1, RateLimiter::availableIn($emailKey), RateLimiter::availableIn($ipKey));

        // Logged once, when the lock starts, not on every refused attempt.
        $audit?->record('auth.lockout', null, null, [], ['email' => $email, 'retry_after' => $seconds]);

        return response()->json([
            'message' => "Too many sign-in attempts. Try again in {$seconds} seconds.",
            'retry_after' => $seconds,
        ], 429, ['Retry-After' => $seconds]);
    }

    private function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(40));
    }
}