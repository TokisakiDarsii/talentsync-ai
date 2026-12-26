<?php

namespace Tests\Feature\Resumes;

use App\Enums\ParseStatus;
use App\Models\ResumeExtraction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecoverStaleResumesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_extractions_that_have_been_stuck_for_a_while_are_failed(): void
    {
        $stuck = ResumeExtraction::factory()->create(['status' => ParseStatus::Processing]);
        $waiting = ResumeExtraction::factory()->create(['status' => ParseStatus::Pending]);
        $done = ResumeExtraction::factory()->parsed()->create();
        DB::table('resume_extractions')->whereIn('id', [$stuck->id, $done->id])->update(['updated_at' => now()->subHour()]);

        $this->artisan('resumes:recover-stale')->assertSuccessful();

        $this->assertSame(ParseStatus::Failed, $stuck->fresh()->status);
        $this->assertStringContainsString('Try again', $stuck->fresh()->error);
        $this->assertSame(ParseStatus::Pending, $waiting->fresh()->status, 'a recent extraction is left alone');
        $this->assertSame(ParseStatus::Parsed, $done->fresh()->status, 'a finished extraction is left alone');
    }
}