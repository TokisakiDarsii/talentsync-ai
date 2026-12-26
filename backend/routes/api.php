<?php

use App\Http\Controllers\Api\AiStatusController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\ApplicationNoteController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\InterviewController;
use App\Http\Controllers\Api\InterviewSessionController;
use App\Http\Controllers\Api\AdminRecruiterController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\JobCategoryController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\MatchController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ResumeController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login']); // throttled inside the controller (per email + IP)
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:password-reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// Signed in (and the account is active)
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    // Account
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::get('/dashboard', [DashboardController::class, 'show']);
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1');
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/password', [ProfileController::class, 'changePassword']);

    // Jobs: everyone can read what they are allowed to see; only recruiters write.
    Route::get('/job-categories', [JobCategoryController::class, 'index']);
    Route::get('/jobs', [JobController::class, 'index']);
    Route::get('/jobs/{id}', [JobController::class, 'show'])->whereNumber('id');

    Route::middleware('role:recruiter')->group(function () {
        Route::post('/jobs', [JobController::class, 'store']);
        Route::put('/jobs/{id}', [JobController::class, 'update'])->whereNumber('id');
        Route::patch('/jobs/{id}/publish', [JobController::class, 'publish'])->whereNumber('id');
        Route::delete('/jobs/{id}', [JobController::class, 'destroy'])->whereNumber('id');

        Route::patch('/applications/{id}/status', [ApplicationController::class, 'updateStatus'])->whereNumber('id');
        Route::get('/applications/{id}/notes', [ApplicationNoteController::class, 'index'])->whereNumber('id');
        Route::post('/applications/{id}/notes', [ApplicationNoteController::class, 'store'])->whereNumber('id');

        // Candidate analysis and ranking: decision support, never a decision.
        Route::get('/applications/{id}/match', [MatchController::class, 'show'])->whereNumber('id');
        Route::put('/applications/{id}/match/override', [MatchController::class, 'override'])->whereNumber('id');
        Route::delete('/applications/{id}/match/override', [MatchController::class, 'clearOverride'])->whereNumber('id');
        Route::get('/jobs/{id}/ranking', [MatchController::class, 'ranking'])->whereNumber('id');
        Route::post('/ai/candidate-matching', [MatchController::class, 'run'])->middleware('throttle:10,1');
        Route::post('/ai/resume-analysis', [MatchController::class, 'run'])->middleware('throttle:10,1');

        // Interview schedule: book, move, cancel and record attendance.
        Route::post('/interviews', [InterviewController::class, 'store']);
        Route::put('/interviews/{id}', [InterviewController::class, 'update'])->whereNumber('id');
        Route::patch('/interviews/{id}/cancel', [InterviewController::class, 'cancel'])->whereNumber('id');
        Route::patch('/interviews/{id}/attendance', [InterviewController::class, 'attendance'])->whereNumber('id');

        // AI interview: questions, evaluation, the recruiter's own review.
        Route::post('/ai/interview/generate', [InterviewSessionController::class, 'generate'])->middleware('throttle:10,1');
        Route::post('/ai/interview/evaluate', [InterviewSessionController::class, 'evaluate'])->middleware('throttle:10,1');
        Route::delete('/interview-sessions/{id}', [InterviewSessionController::class, 'destroy'])->whereNumber('id');
        Route::put('/interview-sessions/{id}/review', [InterviewSessionController::class, 'review'])->whereNumber('id');
    });

    // In-app notifications: everybody only ever sees their own.
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereUuid('id');

    Route::get('/ai/status', [AiStatusController::class, 'show'])->middleware('role:admin,recruiter');

    // Applications, interviews and AI interviews: applicants see their own, recruiters those to their jobs.
    Route::middleware('role:applicant,recruiter')->group(function () {
        Route::get('/applications', [ApplicationController::class, 'index']);
        Route::get('/applications/{id}', [ApplicationController::class, 'show'])->whereNumber('id');
        Route::get('/interviews', [InterviewController::class, 'index']);
        Route::get('/interview-sessions', [InterviewSessionController::class, 'index']);
        Route::get('/interview-sessions/{id}', [InterviewSessionController::class, 'show'])->whereNumber('id');
    });

    Route::middleware('role:applicant')->group(function () {
        Route::post('/applications', [ApplicationController::class, 'store']);
        Route::post('/applications/{id}/withdraw', [ApplicationController::class, 'withdraw'])->whereNumber('id');

        Route::post('/interview-sessions/{id}/start', [InterviewSessionController::class, 'start'])->whereNumber('id');
        Route::post('/interview-sessions/{id}/answers', [InterviewSessionController::class, 'answer'])->whereNumber('id');
        Route::post('/interview-sessions/{id}/submit', [InterviewSessionController::class, 'submit'])->whereNumber('id');
        Route::post('/interview-sessions/{id}/abandon', [InterviewSessionController::class, 'abandon'])->whereNumber('id');
    });

    // Resumes: applicants manage their own; recruiters can only read what was sent to them.
    Route::middleware('role:applicant')->group(function () {
        Route::get('/resumes', [ResumeController::class, 'index']);
        Route::post('/resumes/upload', [ResumeController::class, 'upload'])->middleware('throttle:10,1');
        Route::post('/resumes/{id}/parse', [ResumeController::class, 'parse'])->whereNumber('id')->middleware('throttle:10,1');
        Route::put('/resumes/{id}/extraction', [ResumeController::class, 'saveExtraction'])->whereNumber('id');
        Route::delete('/resumes/{id}', [ResumeController::class, 'destroy'])->whereNumber('id');
    });

    Route::middleware('role:applicant,recruiter')->group(function () {
        Route::get('/resumes/{id}', [ResumeController::class, 'show'])->whereNumber('id');
        Route::get('/resumes/{id}/file', [ResumeController::class, 'download'])->whereNumber('id')->middleware('throttle:60,1');
    });
// Admin: only administrators can create recruiter accounts.
Route::middleware('role:admin')->group(function () {
    Route::post('/admin/recruiters', [AdminRecruiterController::class, 'store'])
        ->middleware('throttle:register');
});

// Reports: administrators see all records; recruiters see their own jobs.
Route::middleware('role:admin,recruiter')->group(function () {
    Route::get('/reports/{type}/export', [ReportController::class, 'export']);
    Route::get('/reports/{type}', [ReportController::class, 'show']);
});
});