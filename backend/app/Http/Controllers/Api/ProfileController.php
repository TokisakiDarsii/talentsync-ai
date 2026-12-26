<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SessionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($request->user())]);
    }

    public function update(UpdateProfileRequest $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $user->update(['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'location' => $data['location'] ?? null]);
        $changed = array_keys($user->getChanges());

        if ($user->isApplicant()) {
            $profile = $user->applicantProfile ?? $user->applicantProfile()->create([]);
            $profile->update(['headline' => $data['headline'] ?? null]);
        } elseif ($user->isRecruiter()) {
            $profile = $user->recruiterProfile ?? $user->recruiterProfile()->create([]);
            $profile->update(['company' => $data['company'] ?? null, 'job_title' => $data['job_title'] ?? null]);
        }

        $audit->record('profile.updated', $user, $user, [], ['fields' => $changed]);

        return response()->json(['data' => $this->payload($user->refresh())]);
    }

    public function changePassword(ChangePasswordRequest $request, AuditLogger $audit, SessionManager $sessions): JsonResponse
    {
        $user = $request->user();

        $user->forceFill(['password' => $request->validated('password'), 'remember_token' => Str::random(60)])->save();

        // Everyone else who was signed in with the old password is signed out.
        $sessions->endOthers($user, $request->hasSession() ? $request->session()->getId() : null);
        $audit->record('auth.password_changed', $user, $user);

        return response()->json(['message' => 'Password changed.']);
    }

    /** @return array<string, mixed> */
    private function payload(User $user): array
    {
        $common = ['phone' => $user->phone ?? '', 'location' => $user->location ?? ''];

        $profile = match ($user->role) {
            UserRole::Applicant => $common + ['headline' => $user->applicantProfile?->headline ?? ''],
            UserRole::Recruiter => $common + [
                'company' => $user->recruiterProfile?->company ?? '',
                'job_title' => $user->recruiterProfile?->job_title ?? '',
            ],
            UserRole::Admin => $common,
        };

        return ['user' => (new UserResource($user))->resolve(), 'profile' => $profile];
    }
}