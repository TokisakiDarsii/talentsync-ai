<?php

namespace App\Services\Resumes;

use App\Models\Resume;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Link;
use PhpOffice\PhpWord\Element\ListItem;
use PhpOffice\PhpWord\Element\ListItemRun;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Element\Title;
use PhpOffice\PhpWord\IOFactory;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

class ResumeTextExtractor
{
    public const MAX_CHARS = 100000;
    private const MAX_PDF_PAGES = 40;
    private const GENERIC = 'We could not read text from this file. Try another copy or run extraction again.';

    /** @throws ResumeParseException */
    public function extract(Resume $resume): string
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($resume->stored_path)) {
            throw new ResumeParseException('The file is no longer available. Upload it again.');
        }

        $path = $disk->path($resume->stored_path);

        $text = match ($resume->mime) {
            ResumeFileInspector::PDF => $this->pdfText($path),
            ResumeFileInspector::DOCX => $this->docxText($path),
            default => throw new ResumeParseException('Only PDF and DOCX files are supported.'),
        };

        $text = $this->clean($text);

        if (mb_strlen($text) < 40) {
            throw new ResumeParseException('No readable text was found in this file. Scanned images are not supported: upload a text-based PDF or a Word file.');
        }

        return $text;
    }

    private function pdfText(string $path): string
    {
        @ini_set('memory_limit', '512M');

        try {
            $config = new Config();
            $config->setRetainImageContent(false);
            $pdf = (new Parser([], $config))->parseFile($path);

            if (count($pdf->getPages()) > self::MAX_PDF_PAGES) {
                throw new ResumeParseException('This PDF has too many pages for a resume (the limit is '.self::MAX_PDF_PAGES.').');
            }

            return $pdf->getText();
        } catch (ResumeParseException $e) {
            throw $e;
        } catch (Throwable $e) {
            logger()->notice('A resume PDF could not be read.', ['reason' => $e->getMessage()]);

            $message = strtolower($e->getMessage());
            if (str_contains($message, 'secured') || str_contains($message, 'encrypt') || str_contains($message, 'password')) {
                throw new ResumeParseException('This PDF is password-protected. Remove the password and upload it again.');
            }

            throw new ResumeParseException(self::GENERIC);
        }
    }

    private function docxText(string $path): string
    {
        try {
            $phpWord = IOFactory::load($path, 'Word2007');
        } catch (Throwable $e) {
            logger()->notice('A resume DOCX could not be read.', ['reason' => $e->getMessage()]);

            throw new ResumeParseException(self::GENERIC);
        }

        $lines = [];
        foreach ($phpWord->getSections() as $section) {
            $this->collect($section->getElements(), $lines);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  iterable<object>  $elements
     * @param  list<string>  $lines
     */
    private function collect(iterable $elements, array &$lines): void
    {
        foreach ($elements as $element) {
            if ($element instanceof Table) {
                foreach ($element->getRows() as $row) {
                    $cells = [];
                    foreach ($row->getCells() as $cell) {
                        $cellLines = [];
                        $this->collect($cell->getElements(), $cellLines);
                        $cells[] = trim(implode(' ', $cellLines));
                    }
                    $lines[] = implode(' | ', array_filter($cells, fn (string $c) => $c !== ''));
                }
            } elseif ($element instanceof ListItemRun) {
                $lines[] = '- '.$this->runText($element);
            } elseif ($element instanceof ListItem) {
                $lines[] = '- '.$this->plain($element->getTextObject());
            } elseif ($element instanceof Title) {
                $lines[] = $this->plain($element->getText());
            } elseif ($element instanceof TextRun) {
                $lines[] = $this->runText($element);
            } elseif ($element instanceof Text || $element instanceof Link) {
                $lines[] = (string) $element->getText();
            } elseif ($element instanceof AbstractContainer) {
                $this->collect($element->getElements(), $lines);
            }
        }
    }

    private function runText(AbstractContainer $run): string
    {
        $parts = [];
        foreach ($run->getElements() as $child) {
            if ($child instanceof Text || $child instanceof Link) {
                $parts[] = (string) $child->getText();
            } elseif ($child instanceof AbstractContainer) {
                $parts[] = $this->runText($child);
            }
        }

        return implode('', $parts);
    }

    private function plain(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if ($value instanceof AbstractContainer) {
            return $this->runText($value);
        }
        if ($value instanceof Text || $value instanceof Link) {
            return (string) $value->getText();
        }

        return '';
    }

    private function clean(string $text): string
    {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\f", "\t", "\u{00A0}"], ["\n", "\n", "\n", ' ', ' '], $text);
        $text = preg_replace('/[^\P{C}\n]+/u', '', $text) ?? '';     // control characters, except new lines
        $text = preg_replace('/ {3,}/', '  ', $text) ?? '';
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? '';

        return mb_substr(trim($text), 0, self::MAX_CHARS);
    }
}