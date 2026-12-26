<?php

namespace App\Services\Resumes;

use ZipArchive;

class ResumeFileInspector
{
    public const PDF = 'application/pdf';
    public const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const MAX_ZIP_ENTRIES = 2000;
    private const MAX_UNCOMPRESSED_BYTES = 100 * 1024 * 1024;

    /**
     * Decides what a file really is from its content. The name only says what the person expects it to be,
     * and the content has to agree. The browser's own claim about the type is never used.
     *
     * @return array{type: string, extension: string}|array{error: string}
     */
    public function inspect(string $path, string $clientName): array
    {
        $extension = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));

        if ($extension === 'pdf') {
            return $this->looksLikePdf($path) ? ['type' => self::PDF, 'extension' => 'pdf'] : ['error' => 'damaged'];
        }

        if ($extension === 'docx') {
            return $this->looksLikeDocx($path) ? ['type' => self::DOCX, 'extension' => 'docx'] : ['error' => 'damaged'];
        }

        return ['error' => 'type'];
    }

    private function looksLikePdf(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $head = (string) fread($handle, 1024);
        fclose($handle);

        return str_contains($head, '%PDF-');
    }

    private function looksLikeDocx(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $signature = (string) fread($handle, 4);
        fclose($handle);
        if ($signature !== "PK\x03\x04") {
            return false;
        }

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ZIP_ENTRIES) {
                return false;
            }

            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    return false;
                }
                $total += (int) $stat['size'];
                // Guards against zip bombs and path tricks.
                if ($total > self::MAX_UNCOMPRESSED_BYTES || str_contains($stat['name'], '..') || str_starts_with($stat['name'], '/')) {
                    return false;
                }
            }

            return $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false;
        } finally {
            $zip->close();
        }
    }
}