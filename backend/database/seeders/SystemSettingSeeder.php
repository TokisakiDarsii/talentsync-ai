<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['matching.weights', ['required_skills' => 45, 'preferred_skills' => 15, 'experience' => 25, 'education' => 15], 'matching'],
            ['matching.thresholds', ['strong' => 75, 'partial' => 50], 'matching'],
            ['ai.enabled', true, 'ai'],
            ['ai.provider', 'ollama', 'ai'],
            ['ai.base_url', 'http://127.0.0.1:11434', 'ai'],
            ['ai.model', 'qwen2.5:3b', 'ai'],
            ['ai.timeout_seconds', 180, 'ai'],
            ['ai.max_retries', 2, 'ai'],
            ['ai.num_ctx', 4096, 'ai'],
            ['interview.max_follow_ups', 2, 'interview'],
            ['interview.session_timeout_minutes', 120, 'interview'],
            ['interview.max_answer_chars', 2000, 'interview'],
            ['uploads.max_resume_kb', 5120, 'uploads'],
            ['auth.max_login_attempts', 5, 'auth'],
            ['mail.from_name', 'RecruitAI', 'mail'],
        ];

        foreach ($defaults as [$key, $value, $group]) {
            if (! SystemSetting::query()->where('key', $key)->exists()) {
                SystemSetting::put($key, $value, $group);
            }
        }
    }
}