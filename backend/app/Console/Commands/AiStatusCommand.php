<?php

namespace App\Console\Commands;

use App\Services\Ai\AiSettings;
use App\Services\Ai\OllamaClient;
use Illuminate\Console\Command;

class AiStatusCommand extends Command
{
    protected $signature = 'ai:status';

    protected $description = 'Checks that the local AI (Ollama) is reachable and has the configured model.';

    public function handle(OllamaClient $client, AiSettings $settings): int
    {
        $status = $client->status(true);

        $this->line('Address : '.$settings->baseUrl());
        $this->line('Model   : '.$status['model']);
        $this->line('Enabled : '.($status['enabled'] ? 'yes' : 'no'));
        $this->line('Running : '.($status['reachable'] ? 'yes' : 'no'));
        $this->line('Model installed : '.($status['model_installed'] ? 'yes' : 'no'));

        if ($status['reachable'] && $status['model_installed']) {
            $this->info($status['message']);

            return self::SUCCESS;
        }

        $this->warn($status['message']);
        $this->line('Matching still works without the AI: it falls back to rule-based explanations.');

        return self::FAILURE;
    }
}