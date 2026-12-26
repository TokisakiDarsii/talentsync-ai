<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $statuses = ['submitted', 'under_review', 'shortlisted', 'interview_scheduled', 'interview_completed', 'for_final_evaluation', 'offered', 'hired', 'rejected', 'withdrawn'];

        Schema::create('applications', function (Blueprint $table) use ($statuses) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->restrictOnDelete();
            $table->foreignId('applicant_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('resume_id')->constrained()->restrictOnDelete();
            $table->text('cover_letter')->nullable();
            $table->enum('status', $statuses)->default('submitted');
            $table->timestamp('status_changed_at')->nullable();
            $table->json('extraction_snapshot')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['job_posting_id', 'applicant_profile_id']);
            $table->index(['job_posting_id', 'status']);
            $table->index('status');
        });

        Schema::create('application_status_histories', function (Blueprint $table) use ($statuses) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->enum('from_status', $statuses)->nullable();
            $table->enum('to_status', $statuses);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('remarks', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['application_id', 'created_at']);
        });

        Schema::create('recruiter_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['application_id', 'created_at']);
        });

        Schema::create('candidate_match_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending')->index();
            $table->unsignedTinyInteger('overall')->nullable()->index();
            $table->enum('level', ['strong', 'partial', 'weak'])->nullable();
            $table->json('criteria')->nullable();
            $table->json('matching_skills')->nullable();
            $table->json('missing_skills')->nullable();
            $table->json('preferred_matching')->nullable();
            $table->json('preferred_missing')->nullable();
            $table->json('analysis')->nullable();
            $table->text('explanation')->nullable();
            $table->json('weights')->nullable();
            $table->string('model', 100)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->enum('override_level', ['strong', 'partial', 'weak'])->nullable();
            $table->string('override_reason', 500)->nullable();
            $table->foreignId('overridden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('overridden_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_match_scores');
        Schema::dropIfExists('recruiter_notes');
        Schema::dropIfExists('application_status_histories');
        Schema::dropIfExists('applications');
    }
};