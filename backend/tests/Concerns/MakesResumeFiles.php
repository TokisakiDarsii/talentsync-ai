<?php

namespace Tests\Concerns;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;

trait MakesResumeFiles
{
    /** @return list<string> */
    protected function sampleResumeLines(): array
    {
        return [
            'Maria Santos',
            'Manila, Philippines | maria.santos@example.com | +63 917 123 4567',
            'Summary',
            'Frontend developer with three years of experience building React applications.',
            'Experience',
            'Frontend Developer, Sample Company',
            'Jan 2022 - Present',
            '- Built React and JavaScript interfaces for internal tools',
            'Junior Developer at Acme Corp 2020 - 2021',
            '- Wrote HTML and CSS',
            'Education',
            'Polytechnic University of the Philippines',
            'Bachelor of Science in Computer Engineering, 2020',
            'Skills',
            'React, JavaScript, Tailwind CSS, SQL',
            'Certifications',
            'AWS Cloud Practitioner',
        ];
    }

    /** A small but valid PDF whose text is the given lines. */
    protected function pdfBytes(array $lines): string
    {
        $stream = "BT\n/F1 12 Tf\n14 TL\n72 720 Td\n";
        foreach ($lines as $line) {
            $stream .= '('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line).") Tj T*\n";
        }
        $stream .= 'ET';

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf('%010d 00000 n '."\n", $offset);
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** A real Word document whose paragraphs are the given lines. */
    protected function docxBytes(array $lines): string
    {
        $word = new PhpWord();
        $section = $word->addSection();
        foreach ($lines as $line) {
            $section->addText($line);
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'docx');
        IOFactory::createWriter($word, 'Word2007')->save($path);
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    protected function fakeFile(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }
}