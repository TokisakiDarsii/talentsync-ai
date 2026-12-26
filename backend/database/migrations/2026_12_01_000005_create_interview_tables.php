<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['generating', 'generation_failed', 'ready', 'in_progress', 'submitted', 'abandoned'])->default('generating')->index();
            $table->enum('evaluation_status', ['none', 'pending', 'processing', 'completed', 'failed'])->default('none');
            $table->unsignedTinyInteger('technical_count')->default(0);
            $table->unsignedTinyInteger('behavioral_count')->default(0);
            $table->text('generation_error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recruiter_comment', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('interview_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_session_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->enum('kind', ['technical', 'behavioral', 'follow_up']);
            $table->string('competency', 100);
            $table->text('text');
            $table->foreignId('parent_question_id')->nullable()->constrained('interview_questions')->nullOnDelete();
            $table->timestamps();

            $table->unique(['interview_session_id', 'position']);
        });

        Schema::create('interview_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_question_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('answer');
            $table->timestamp('answered_at');
            $table->timestamps();
        });

        Schema::create('interview_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('interview_session_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('model', 100)->nullable();
            $table->decimal('overall', 2, 1)->nullable();
            $table->json('criteria')->nullable();
            $table->json('answers')->nullable();
            $table->json('strengths')->nullable();
            $table->json('concerns')->nullable();
            $table->json('suggestions')->nullable();
            $table->text('disclaimer')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('interview_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recruiter_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->enum('type', ['video', 'phone', 'in_person']);
            $table->text('instructions')->nullable();
            $table->enum('status', ['scheduled', 'cancelled'])->default('scheduled');
            $table->string('cancel_reason', 300)->nullable();
            $table->enum('attendance', ['pending', 'attended', 'no_show'])->default('pending');
            $table->timestamps();

            $table->index(['recruiter_id', 'starts_at']);
            $table->index(['application_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interview_schedules');
        Schema::dropIfExists('interview_evaluations');
        Schema::dropIfExists('interview_answers');
        Schema::dropIfExists('interview_questions');
        Schema::dropIfExists('interview_sessions');
    }
};