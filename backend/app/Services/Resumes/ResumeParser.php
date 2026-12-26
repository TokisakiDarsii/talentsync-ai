<?php

namespace App\Services\Resumes;

use App\Enums\ParseStatus;
use App\Models\Resume;
use App\Models\ResumeExtraction;
use App\Models\SystemSetting;
use Throwable;

class ResumeParser
{
    public function __construct(
        private readonly ResumeTextExtractor $text,
        private readonly ResumeExtractor $extractor,
        private readonly OllamaResumeExtractor $ollama,
    ) {
    }

    /** Reads the stored file and saves the result on the resume's extraction row. Never throws for a bad file. */
    public function parse(Resume $resume): void
    {
        $extraction = $resume->extraction ?? $resume->extraction()->create(['status' => ParseStatus::Pending]);
        $extraction->forceFill(['status' => ParseStatus::Processing, 'error' => null])->save();

        try {
            $text = $this->text->extract($resume);

            // Always calculate a deterministic result first. This remains the fallback.
            $result = $this->extractor->extract($text);
            $structured = $result['structured'];
            $model = ResumeExtractor::MODEL;

            // Ollama returns null when disabled, unavailable, or invalid.
            $aiStructured = $this->ollama->extract($text);

            if ($aiStructured !== null) {
                $structured = $this->mergeStructured($structured, $aiStructured);

                $configuredModel = (string) SystemSetting::get('ai.model', 'qwen2.5:3b');
                $model = mb_substr('ollama:' . $configuredModel, 0, 100);
            }

            $extraction->forceFill([
                'status' => ParseStatus::Parsed,
                'raw_text' => $text,
                'structured' => $structured,
                // Keep deterministic confidence until AI extraction accuracy is independently evaluated.
                'confidence' => $result['confidence'],
                'model' => $model,
                'error' => null,
                'parsed_at' => now(),
                'verified_at' => null,
            ])->save();
        } catch (ResumeParseException $e) {
            $this->fail($extraction, $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $this->fail($extraction, 'We could not read text from this file. Try another copy or run extraction again.');
        }
    }

    private function mergeStructured(array $rules, array $ai): array
    {
        foreach ($rules as $field => $fallback) {
            $candidate = $ai[$field] ?? null;

            if (is_string($fallback)) {
                $rules[$field] = is_string($candidate) && trim($candidate) !== ''
                    ? $candidate
                    : $fallback;

                continue;
            }

            if (is_array($fallback)) {
                $rules[$field] = is_array($candidate) && $candidate !== []
                    ? $candidate
                    : $fallback;
            }
        }

        return $rules;
    }

    private function fail(ResumeExtraction $extraction, string $message): void
    {
        $extraction->forceFill([
            'status' => ParseStatus::Failed,
            'error' => $message,
            'structured' => null,
            'confidence' => null,
        ])->save();
    }
}