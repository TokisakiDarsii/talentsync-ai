<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applicant_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_profile_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->enum('source', ['extracted', 'confirmed', 'manual'])->default('manual');
            $table->timestamps();

            $table->unique(['applicant_profile_id', 'name']);
        });

        Schema::create('resumes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_profile_id')->constrained()->cascadeOnDelete();
            $table->string('original_name', 255);
            $table->string('stored_path', 255);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->char('sha256', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['applicant_profile_id', 'created_at']);
        });

        Schema::create('resume_extractions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resume_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('status', ['pending', 'processing', 'parsed', 'failed'])->default('pending')->index();
            $table->longText('raw_text')->nullable();
            $table->json('structured')->nullable();
            $table->decimal('confidence', 3, 2)->nullable();
            $table->string('model', 100)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('parsed_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resume_extractions');
        Schema::dropIfExists('resumes');
        Schema::dropIfExists('applicant_skills');
    }
};