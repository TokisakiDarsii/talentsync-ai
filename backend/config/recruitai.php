<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    'login' => [
        'max_attempts' => 5,       // wrong passwords per email + IP before a lock
        'decay_seconds' => 60,     // how long the count (and the lock) lasts
        'ip_max_attempts' => 20,   // wrong passwords per IP, across all emails
    ],

    // The local AI (Ollama). Admin settings in the database ("ai.*") override these defaults.
    'ai' => [
        'enabled' => (bool) env('AI_ENABLED', true),
        'base_url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'),
        'model' => env('OLLAMA_MODEL', 'qwen2.5:3b'),
        'timeout' => 180,          // seconds to wait for one answer (a CPU-only machine can be slow)
        'connect_timeout' => 3,
        'retries' => 2,            // extra attempts after a server error
        'num_ctx' => 4096,
        'allow_remote' => (bool) env('AI_ALLOW_REMOTE', false), // only turn on for a trusted, access-controlled server
    ],
];