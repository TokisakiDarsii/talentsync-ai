<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recruiter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('job_categories')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('description');
            $table->enum('education_level', ['none', 'high_school', 'associate', 'bachelor', 'master', 'doctorate'])->default('none');
            $table->unsignedTinyInteger('min_experience_years')->default(0);
            $table->enum('employment_type', ['full_time', 'part_time', 'contract', 'internship', 'temporary']);
            $table->string('location', 100);
            $table->date('deadline');
            $table->unsignedSmallInteger('positions')->default(1);
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'deadline']);
            $table->index(['recruiter_id', 'status']);
            $table->index('employment_type');
            $table->index('location');
            $table->index('title');
        });

        Schema::create('job_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->enum('type', ['required', 'preferred']);
            $table->timestamps();

            $table->unique(['job_posting_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_skills');
        Schema::dropIfExists('job_postings');
        Schema::dropIfExists('job_categories');
    }
};