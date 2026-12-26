<?php

namespace Tests\Feature\Resumes;

use App\Models\Resume;
use App\Services\Resumes\ResumeFileInspector;
use App\Services\Resumes\ResumeParseException;
use App\Services\Resumes\ResumeTextExtractor;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesResumeFiles;
use Tests\TestCase;

class ResumeTextExtractorTest extends TestCase
{
    use MakesResumeFiles;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function resume(string $path, string $mime, string $bytes): Resume
    {
        Storage::disk('local')->put($path, $bytes);

        return new Resume(['stored_path' => $path, 'mime' => $mime]);
    }

    public function test_text_is_read_from_a_pdf(): void
    {
        $resume = $this->resume('a/cv.pdf', ResumeFileInspector::PDF, $this->pdfBytes($this->sampleResumeLines()));

        $text = app(ResumeTextExtractor::class)->extract($resume);

        $this->assertStringContainsString('maria.santos@example.com', $text);
        $this->assertStringContainsString('Polytechnic University', $text);
    }

    public function test_text_is_read_from_a_word_document_one_paragraph_per_line(): void
    {
        $resume = $this->resume('a/cv.docx', ResumeFileInspector::DOCX, $this->docxBytes($this->sampleResumeLines()));

        $lines = explode("\n", app(ResumeTextExtractor::class)->extract($resume));

        $this->assertContains('Maria Santos', $lines);
        $this->assertContains('Skills', $lines);
        $this->assertContains('React, JavaScript, Tailwind CSS, SQL', $lines);
    }

    public function test_a_pdf_without_text_is_refused_with_a_clear_message(): void
    {
        $resume = $this->resume('a/scan.pdf', ResumeFileInspector::PDF, $this->pdfBytes([]));

        $this->expectException(ResumeParseException::class);
        $this->expectExceptionMessage('No readable text was found');
        app(ResumeTextExtractor::class)->extract($resume);
    }

    public function test_a_damaged_pdf_is_reported_without_a_stack_trace(): void
    {
        $resume = $this->resume('a/bad.pdf', ResumeFileInspector::PDF, "%PDF-1.4\nthis is not really a pdf");

        $this->expectException(ResumeParseException::class);
        app(ResumeTextExtractor::class)->extract($resume);
    }

    public function test_a_missing_file_is_reported(): void
    {
        $resume = new Resume(['stored_path' => 'a/gone.pdf', 'mime' => ResumeFileInspector::PDF]);

        $this->expectException(ResumeParseException::class);
        $this->expectExceptionMessage('no longer available');
        app(ResumeTextExtractor::class)->extract($resume);
    }
}