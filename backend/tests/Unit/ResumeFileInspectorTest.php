<?php

namespace Tests\Unit;

use App\Services\Resumes\ResumeFileInspector;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\MakesResumeFiles;
use ZipArchive;

class ResumeFileInspectorTest extends TestCase
{
    use MakesResumeFiles;

    /** @var list<string> */
    private array $temp = [];

    protected function tearDown(): void
    {
        foreach ($this->temp as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function inspect(string $bytes, string $name): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'insp');
        $this->temp[] = $path;
        file_put_contents($path, $bytes);

        return (new ResumeFileInspector())->inspect($path, $name);
    }

    private function zipBytes(array $entries): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $this->temp[] = $path;
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return (string) file_get_contents($path);
    }

    public function test_a_real_pdf_is_accepted(): void
    {
        $this->assertSame(
            ['type' => ResumeFileInspector::PDF, 'extension' => 'pdf'],
            $this->inspect($this->pdfBytes(['Hello']), 'My CV.PDF'),
        );
    }

    public function test_a_real_word_document_is_accepted(): void
    {
        $this->assertSame(
            ['type' => ResumeFileInspector::DOCX, 'extension' => 'docx'],
            $this->inspect($this->docxBytes(['Hello']), 'cv.docx'),
        );
    }

    public function test_other_file_types_are_refused_by_name(): void
    {
        $this->assertSame(['error' => 'type'], $this->inspect('plain text', 'notes.txt'));
        $this->assertSame(['error' => 'type'], $this->inspect($this->pdfBytes(['x']), 'cv.doc'));
        $this->assertSame(['error' => 'type'], $this->inspect($this->pdfBytes(['x']), 'cv'));
    }

    public function test_the_content_must_match_the_name(): void
    {
        $this->assertSame(['error' => 'damaged'], $this->inspect('this is not a pdf at all', 'cv.pdf'));
        $this->assertSame(['error' => 'damaged'], $this->inspect($this->docxBytes(['x']), 'cv.pdf'));
        $this->assertSame(['error' => 'damaged'], $this->inspect($this->pdfBytes(['x']), 'cv.docx'));
        $this->assertSame(['error' => 'damaged'], $this->inspect('', 'cv.pdf'));
    }

    public function test_a_zip_that_is_not_a_word_document_is_refused(): void
    {
        $this->assertSame(['error' => 'damaged'], $this->inspect($this->zipBytes(['readme.txt' => 'hello']), 'cv.docx'));
        $this->assertSame(['error' => 'damaged'], $this->inspect($this->zipBytes(['[Content_Types].xml' => '<x/>']), 'cv.docx'));
    }

    public function test_a_zip_with_an_absurd_number_of_entries_is_refused(): void
    {
        $entries = ['[Content_Types].xml' => '<x/>', 'word/document.xml' => '<x/>'];
        for ($i = 0; $i < 2001; $i++) {
            $entries["filler/{$i}.txt"] = 'x';
        }

        $this->assertSame(['error' => 'damaged'], $this->inspect($this->zipBytes($entries), 'cv.docx'));
    }
}