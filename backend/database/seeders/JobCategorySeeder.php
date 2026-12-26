<?php

namespace Database\Seeders;

use App\Models\JobCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class JobCategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Engineering', 'Design', 'Marketing', 'Operations', 'Human Resources'] as $name) {
            JobCategory::query()->firstOrCreate(['name' => $name], ['slug' => Str::slug($name), 'is_active' => true]);
        }
    }
}