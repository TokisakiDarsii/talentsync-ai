<?php

namespace Tests\Feature\Resumes;

use App\Models\SystemSetting;
use App\Services\Resumes\OllamaResumeExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OllamaResumeExtractorTest extends TestCase
{
    use RefreshDatabase;

    private function configureOllama(): void
    {
        SystemSetting::put('ai.provider', 'ollama', 'ai');
        SystemSetting::put('ai.base_url', 'http://127.0.0.1:11434', 'ai');
        SystemSetting::put('ai.model', 'qwen2.5:3b', 'ai');
        SystemSetting::put('ai.timeout_seconds', 180, 'ai');
        SystemSetting::put('ai.max_retries', 1, 'ai');
        SystemSetting::put('ai.num_ctx', 4096, 'ai');
    }

    private function validResponse(): array
    {
        return [
            'full_name' => 'Maria Santos',
            'email' => 'maria@example.com',
            'phone' => '09171234567',
            'location' => 'Pampanga',
            'summary' => 'Software developer',
            'skills' => ['PHP', 'Laravel', 'React'],
            'education' => [
                [
                    'institution' => 'Sample University',
                    'degree' => 'Bachelor of Science',
                    'field' => 'Computer Science',
                    'year' => '2024',
                ],
            ],
            'experience' => [
                [
                    'company' => 'Sample Company',
                    'title' => 'Developer',
                    'period' => '2022 - 2024',
                    'description' => 'Developed web applications.',
                ],
            ],
            'certifications' => ['PHP Certificate'],
            'keywords' => ['software', 'development'],
        ];
    }

    public function test_it_extracts_resume_data_using_ollama(): void
    {
        $this->configureOllama();

        Http::fake([
            '*' => Http::response([
                'response' => json_encode($this->validResponse()),
                'done' => true,
            ], 200),
        ]);

        $result = app(OllamaResumeExtractor::class)->extract(
            'Maria Santos maria@example.com PHP Laravel React'
        );

        $this->assertNotNull($result);
        $this->assertSame('Maria Santos', $result['full_name']);
        $this->assertSame('maria@example.com', $result['email']);
        $this->assertContains('Laravel', $result['skills']);
        $this->assertSame('Sample Company', $result['experience'][0]['company']);

        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/api/generate')
                && $request['model'] === 'qwen2.5:3b'
                && $request['stream'] === false
                && $request['format'] === 'json';
        });
    }

    public function test_invalid_json_returns_null_for_fallback(): void
    {
        $this->configureOllama();

        Http::fake([
            '*' => Http::response([
                'response' => 'This is not valid JSON',
            ], 200),
        ]);

        $result = app(OllamaResumeExtractor::class)->extract('Sample resume text');

        $this->assertNull($result);
    }

    public function test_invalid_structure_returns_null_for_fallback(): void
    {
        $this->configureOllama();

        Http::fake([
            '*' => Http::response([
                'response' => json_encode([
                    'full_name' => ['invalid type'],
                ]),
            ], 200),
        ]);

        $result = app(OllamaResumeExtractor::class)->extract('Sample resume text');

        $this->assertNull($result);
    }

    public function test_http_failure_returns_null_for_fallback(): void
    {
        $this->configureOllama();

        Http::fake([
            '*' => Http::response(['error' => 'Ollama unavailable'], 500),
        ]);

        $result = app(OllamaResumeExtractor::class)->extract('Sample resume text');

        $this->assertNull($result);
    }

    public function test_non_ollama_provider_does_not_send_a_request(): void
    {
        SystemSetting::put('ai.provider', 'rules', 'ai');

        Http::fake();

        $result = app(OllamaResumeExtractor::class)->extract('Sample resume text');

        $this->assertNull($result);
        Http::assertNothingSent();
    }
}