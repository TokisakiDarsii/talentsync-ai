<?php

namespace Tests\Feature\Ai;

use App\Models\SystemSetting;
use App\Services\Ai\AiInvalidResponseException;
use App\Services\Ai\AiUnavailableException;
use App\Services\Ai\OllamaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OllamaClientTest extends TestCase
{
    use RefreshDatabase;

    private const SCHEMA = ['type' => 'object', 'properties' => ['summary' => ['type' => 'string']], 'required' => ['summary']];
    private const RULES = ['summary' => ['required', 'string', 'min:3']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableAi();
    }

    private function ask(): array
    {
        return app(OllamaClient::class)->chatJson('Be brief.', 'Say hello.', self::SCHEMA, self::RULES);
    }

    public function test_it_asks_for_structured_json_without_streaming_and_returns_the_validated_answer(): void
    {
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer(['summary' => 'Hello there', 'extra' => 'dropped']))]);

        $answer = $this->ask();

        $this->assertSame(['summary' => 'Hello there'], $answer);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://127.0.0.1:11434/api/chat'
            && $r['stream'] === false
            && $r['format'] === self::SCHEMA
            && $r['model'] === 'qwen2.5:3b'
            && $r['options']['temperature'] <= 0.2
            && $r['messages'][0]['role'] === 'system'
            && $r['messages'][1]['content'] === 'Say hello.');
    }

    public function test_a_malformed_answer_is_repaired_by_asking_once_more(): void
    {
        Http::fake(['*/api/chat' => Http::sequence()
            ->push(['message' => ['role' => 'assistant', 'content' => 'Sure! Here you go: {summary']])
            ->push($this->ollamaAnswer(['summary' => 'Hello there']))]);

        $this->assertSame(['summary' => 'Hello there'], $this->ask());

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r['messages']), 'ONLY valid JSON'));
    }

    public function test_an_answer_that_fails_validation_twice_is_refused(): void
    {
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer(['summary' => 'x']))]);

        $this->expectException(AiInvalidResponseException::class);
        try {
            $this->ask();
        } finally {
            Http::assertSentCount(2);
        }
    }

    public function test_a_server_error_is_retried_and_then_succeeds(): void
    {
        Http::fake(['*/api/chat' => Http::sequence()->pushStatus(503)->push($this->ollamaAnswer(['summary' => 'Hello there']))]);

        $this->assertSame(['summary' => 'Hello there'], $this->ask());
        Http::assertSentCount(2);
    }

    public function test_a_server_error_that_never_goes_away_gives_up_after_the_retries(): void
    {
        Http::fake(['*/api/chat' => Http::response('boom', 500)]);

        try {
            $this->ask();
            $this->fail('An exception was expected.');
        } catch (AiUnavailableException $e) {
            $this->assertStringContainsString('500', $e->getMessage());
        }

        Http::assertSentCount(3);   // the first try and the two retries from the defaults
    }

    public function test_a_missing_model_is_reported_without_retrying(): void
    {
        Http::fake(['*/api/chat' => Http::response(['error' => "model 'qwen2.5:3b' not found"], 404)]);

        try {
            $this->ask();
            $this->fail('An exception was expected.');
        } catch (AiUnavailableException $e) {
            $this->assertStringContainsString('not installed', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_when_the_service_is_not_running_later_calls_do_not_even_try_for_a_while(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 7: Failed to connect to 127.0.0.1 port 11434');
        });

        foreach ([1, 2] as $_) {
            try {
                $this->ask();
                $this->fail('An exception was expected.');
            } catch (AiUnavailableException $e) {
                $this->assertStringContainsString('not reachable', $e->getMessage());
            }
        }

        $this->assertSame(1, $calls, 'the second call must not reach the network');
    }

    public function test_a_slow_answer_is_not_mistaken_for_a_service_that_is_down(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: Operation timed out after 180000 milliseconds');
        });

        foreach ([1, 2] as $_) {
            try {
                $this->ask();
                $this->fail('An exception was expected.');
            } catch (AiUnavailableException $e) {
                $this->assertStringContainsString('too long', $e->getMessage());
            }
        }

        $this->assertSame(2, $calls);
    }

    public function test_nothing_is_sent_when_the_ai_is_turned_off(): void
    {
        config(['recruitai.ai.enabled' => false]);
        Http::fake();

        $this->expectException(AiUnavailableException::class);
        try {
            $this->ask();
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_the_admin_setting_can_turn_the_ai_off(): void
    {
        SystemSetting::put('ai.enabled', false, 'ai');
        Http::fake();

        $this->expectException(AiUnavailableException::class);
        $this->ask();
    }

    public function test_a_remote_address_is_ignored_unless_the_server_was_explicitly_allowed_to_use_one(): void
    {
        SystemSetting::put('ai.base_url', 'http://evil.example.com:11434', 'ai');
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer(['summary' => 'Hello there']))]);

        $this->ask();

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'http://127.0.0.1:11434/'));
    }

    public function test_a_remote_address_is_used_when_explicitly_allowed(): void
    {
        config(['recruitai.ai.allow_remote' => true]);
        SystemSetting::put('ai.base_url', 'http://ai.internal.example:11434/', 'ai');
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer(['summary' => 'Hello there']))]);

        $this->ask();

        Http::assertSent(fn (Request $r) => $r->url() === 'http://ai.internal.example:11434/api/chat');
    }

    public function test_the_model_and_limits_come_from_the_settings_within_safe_bounds(): void
    {
        SystemSetting::put('ai.model', 'llama3.2:1b', 'ai');
        SystemSetting::put('ai.num_ctx', 999999, 'ai');
        Http::fake(['*/api/chat' => Http::response($this->ollamaAnswer(['summary' => 'Hello there']))]);

        $this->ask();

        Http::assertSent(fn (Request $r) => $r['model'] === 'llama3.2:1b' && $r['options']['num_ctx'] === 16384);
    }

    public function test_the_status_says_when_the_model_is_installed(): void
    {
        Http::fake(['*/api/tags' => Http::response(['models' => [['name' => 'qwen2.5:3b', 'model' => 'qwen2.5:3b']]])]);

        $status = app(OllamaClient::class)->status(true);

        $this->assertTrue($status['reachable']);
        $this->assertTrue($status['model_installed']);
        $this->assertSame('The local AI is ready.', $status['message']);
    }

    public function test_the_status_tells_you_which_command_installs_a_missing_model(): void
    {
        Http::fake(['*/api/tags' => Http::response(['models' => [['name' => 'llama3.2:1b']]])]);

        $status = app(OllamaClient::class)->status(true);

        $this->assertTrue($status['reachable']);
        $this->assertFalse($status['model_installed']);
        $this->assertStringContainsString('ollama pull qwen2.5:3b', $status['message']);
    }

    public function test_the_status_says_when_the_service_is_not_running(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect'));

        $status = app(OllamaClient::class)->status(true);

        $this->assertFalse($status['reachable']);
        $this->assertStringContainsString('not running', $status['message']);
    }
}