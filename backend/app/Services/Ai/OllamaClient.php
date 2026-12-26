<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Sleep;
use Throwable;

/** Talks to a locally hosted Ollama. Never throws anything except the two AI exceptions. */
final class OllamaClient
{
    private const DOWN_KEY = 'ai.ollama.down';
    private const DOWN_SECONDS = 30;
    private const STATUS_KEY = 'ai.status';

    public function __construct(private readonly AiSettings $settings)
    {
    }

    /** @return array{enabled: bool, reachable: bool, model: string, model_installed: bool, message: string} */
    public function status(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::STATUS_KEY);
        }

        return Cache::remember(self::STATUS_KEY, 15, fn () => $this->checkStatus());
    }

    /**
     * Asks the model for a JSON answer. The answer is validated; one malformed answer is repaired by asking again.
     *
     * @param  array<string, mixed>  $schema  JSON schema sent to Ollama so it constrains its output
     * @param  array<string, mixed>  $rules  Laravel validation rules for the decoded answer
     * @return array<string, mixed>
     *
     * @throws AiUnavailableException
     * @throws AiInvalidResponseException
     */
    public function chatJson(string $system, string $user, array $schema, array $rules, int $maxTokens = 500): array
    {
        if (! $this->settings->enabled()) {
            throw new AiUnavailableException('AI features are turned off.');
        }
        if (Cache::get(self::DOWN_KEY)) {
            throw new AiUnavailableException('The local AI service is not reachable.');
        }

        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ];

        for ($try = 1; $try <= 2; $try++) {
            $content = $this->request($messages, $schema, $maxTokens);
            $data = json_decode($content, true);

            if (is_array($data)) {
                $validator = Validator::make($data, $rules);
                if (! $validator->fails()) {
                    return $validator->validated();
                }
            }

            $messages[] = ['role' => 'assistant', 'content' => $content];
            $messages[] = ['role' => 'user', 'content' => 'That was not valid. Reply again with ONLY valid JSON in the required format.'];
        }

        throw new AiInvalidResponseException('The AI did not return a usable answer.');
    }

    /** @param  list<array{role: string, content: string}>  $messages */
    private function request(array $messages, array $schema, int $maxTokens): string
    {
        $retries = $this->settings->retries();
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $response = Http::baseUrl($this->settings->baseUrl())
                    ->connectTimeout($this->settings->connectTimeout())
                    ->timeout($this->settings->timeout())
                    ->acceptJson()
                    ->post('/api/chat', [
                        'model' => $this->settings->model(),
                        'messages' => $messages,
                        'stream' => false,
                        'format' => $schema,
                        'keep_alive' => '10m',
                        'options' => [
                            'temperature' => 0.1,
                            'num_ctx' => $this->settings->numCtx(),
                            'num_predict' => $maxTokens,
                        ],
                    ]);
            } catch (ConnectionException $e) {
                // A slow answer is not the same as a service that is down.
                if (str_contains(strtolower($e->getMessage()), 'timed out')) {
                    throw new AiUnavailableException('The AI took too long to answer.', 0, $e);
                }

                Cache::put(self::DOWN_KEY, true, self::DOWN_SECONDS);
                throw new AiUnavailableException('The local AI service is not reachable.', 0, $e);
            }

            if ($response->successful()) {
                $content = $response->json('message.content');
                if (! is_string($content) || trim($content) === '') {
                    throw new AiInvalidResponseException('The AI returned an empty answer.');
                }

                return $content;
            }

            if ($response->status() === 404) {
                throw new AiUnavailableException('The AI model is not installed on the server.');
            }

            if ($response->serverError() && $attempt <= $retries) {
                Sleep::for($attempt)->seconds();

                continue;
            }

            throw new AiUnavailableException('The local AI service returned an error ('.$response->status().').');
        }
    }

    /** @return array{enabled: bool, reachable: bool, model: string, model_installed: bool, message: string} */
    private function checkStatus(): array
    {
        $model = $this->settings->model();
        $base = ['enabled' => $this->settings->enabled(), 'reachable' => false, 'model' => $model, 'model_installed' => false];

        if (! $base['enabled']) {
            return $base + ['message' => 'AI features are turned off.'];
        }

        try {
            $response = Http::baseUrl($this->settings->baseUrl())
                ->connectTimeout(3)
                ->timeout(5)
                ->acceptJson()
                ->get('/api/tags');
        } catch (Throwable) {
            Cache::put(self::DOWN_KEY, true, self::DOWN_SECONDS);

            return $base + ['message' => 'The local AI service (Ollama) is not running. Start Ollama and try again.'];
        }

        if (! $response->successful()) {
            return $base + ['message' => 'The local AI service returned an error ('.$response->status().').'];
        }

        Cache::forget(self::DOWN_KEY);

        $names = [];
        foreach ((array) $response->json('models', []) as $entry) {
            $names[] = strtolower((string) ($entry['name'] ?? ''));
            $names[] = strtolower((string) ($entry['model'] ?? ''));
        }

        $wanted = strtolower($model);
        if (! str_contains($wanted, ':')) {
            $wanted .= ':latest';
        }
        $installed = in_array($wanted, $names, true);

        return [
            'enabled' => true,
            'reachable' => true,
            'model' => $model,
            'model_installed' => $installed,
            'message' => $installed
                ? 'The local AI is ready.'
                : "The AI model is not installed. Run: ollama pull {$model}",
        ];
    }
}