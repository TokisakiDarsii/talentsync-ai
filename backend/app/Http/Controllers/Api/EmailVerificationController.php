<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    // Opened from the link in the email. Works from any device: the signed URL and the email hash prove it is genuine.
    public function verify(Request $request, AuditLogger $audit, string $id, string $hash): RedirectResponse
    {
        $app = rtrim(config('recruitai.frontend_url'), '/');
        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect($app.'/login?verified=invalid');
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
            $audit->record('auth.email_verified', $user, $user);
        }

        return redirect($app.'/login?verified=1');
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email is already verified.']);
        }

        rescue(fn () => $user->sendEmailVerificationNotification(), report: true);

        return response()->json(['message' => 'Verification link sent.'], 202);
    }
}