<?php

namespace App\Services\Ai;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Log;

/** Reads the AI configuration (admin settings first, then the defaults) and keeps every value inside safe limits. */
final class AiSettings
{
    private const DEFAULT_URL = 'http://127.0.0.1:11434';
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

    public function enabled(): bool
    {
        return (bool) SystemSetting::get('ai.enabled', config('recruitai.ai.enabled', true));
    }

    // Only a local address is accepted unless the server was explicitly allowed to use a remote one.
    // This stops a settings change from making the server call arbitrary hosts.
    public function baseUrl(): string
    {
        $url = trim((string) SystemSetting::get('ai.base_url', config('recruitai.ai.base_url', self::DEFAULT_URL)));
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $valid = in_array($parts['scheme'] ?? '', ['http', 'https'], true) && $host !== '';

        if ($valid && ! in_array($host, self::LOCAL_HOSTS, true) && ! config('recruitai.ai.allow_remote')) {
            Log::warning('The configured AI address is not local and was ignored.');
            $valid = false;
        }

        return $valid ? rtrim($url, '/') : self::DEFAULT_URL;
    }

    public function model(): string
    {
        $model = trim((string) SystemSetting::get('ai.model', config('recruitai.ai.model', 'qwen2.5:3b')));

        return preg_match('/^[A-Za-z0-9._:\/\-]{1,100}$/', $model) === 1 ? $model : 'qwen2.5:3b';
    }

    public function timeout(): int
    {
        return $this->clamp(SystemSetting::get('ai.timeout_seconds', config('recruitai.ai.timeout', 180)), 5, 600);
    }

    public function connectTimeout(): int
    {
        return $this->clamp(config('recruitai.ai.connect_timeout', 3), 1, 30);
    }

    public function retries(): int
    {
        return $this->clamp(SystemSetting::get('ai.max_retries', config('recruitai.ai.retries', 2)), 0, 4);
    }

    public function numCtx(): int
    {
        return $this->clamp(SystemSetting::get('ai.num_ctx', config('recruitai.ai.num_ctx', 4096)), 1024, 16384);
    }

    private function clamp(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }
}