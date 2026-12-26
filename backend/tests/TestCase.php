<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // Safety net: tests wipe the database, so they may only run against a *_test database.
        $database = $_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: '';
        if (! str_ends_with((string) $database, '_test')) {
            throw new \RuntimeException("Refusing to run tests: phpunit.xml must set DB_DATABASE to a *_test database (found '{$database}').");
        }

        parent::setUp();

        // Reset Sanctum's cached user for bearer-token requests, but preserve users set by actingAs() in tests.
        $this->app['events']->listen(RouteMatched::class, function () {
            if (request()->bearerToken()) {
                $guard = $this->app['auth']->guard('sanctum');
                if (method_exists($guard, 'forgetUser')) {
                    $guard->forgetUser();
                }
            }
        });

        // No test may reach a real Ollama. The AI is off unless a test turns it on, and then every HTTP call must be faked.
        config(['recruitai.ai.enabled' => false]);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    protected function enableAi(): void
    {
        config(['recruitai.ai.enabled' => true]);
    }

    /** What Ollama's /api/chat answers when the model replied with this JSON. */
    protected function ollamaAnswer(array $content): array
    {
        return ['message' => ['role' => 'assistant', 'content' => json_encode($content)], 'done' => true];
    }

    /** Makes the request look like it comes from the React app, so it gets a cookie session like in the browser. */
    protected function asSpa(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/']);
    }
}