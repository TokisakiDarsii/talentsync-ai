<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateRecruiterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminRecruiterController extends Controller
{
    public function store(CreateRecruiterRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $recruiter = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $recruiter->forceFill([
                'role' => UserRole::Recruiter,
                'is_active' => true,
            ])->save();

            $recruiter->recruiterProfile()->create([
                'company' => $data['company'] ?? null,
                'job_title' => $data['job_title'] ?? null,
            ]);

            return $recruiter;
        });

        // Send verification email without allowing mail errors to block account creation.
        rescue(fn () => $user->sendEmailVerificationNotification(), report: true);

        // Never include passwords or other credentials in audit data.
        $audit->record('admin.recruiter_created', $request->user(), $user, [], [
            'name' => $user->name,
            'email' => $user->email,
            'role' => UserRole::Recruiter->value,
            'company' => $data['company'] ?? null,
            'job_title' => $data['job_title'] ?? null,
        ]);

        return (new UserResource($user))->response()->setStatusCode(201);
    }
}