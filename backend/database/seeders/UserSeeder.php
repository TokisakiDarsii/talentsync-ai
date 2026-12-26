<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\ApplicantProfile;
use App\Models\RecruiterProfile;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->seedFirstAdministrator();

            return;
        }

        // Never create another Admin if one already exists,
        // including soft-deleted Admin accounts.
        if (User::withTrashed()->where('role', UserRole::Admin->value)->exists()) {
            $this->command?->info('An administrator already exists. Skipping sample account creation.');

            return;
        }

        // Development and testing only. The password is "password".
        User::factory()->admin()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
        ]);

        $recruiter = User::factory()->recruiter()->create([
            'name' => 'Rita Recruiter',
            'email' => 'recruiter@example.com',
            'location' => 'Manila',
        ]);

        RecruiterProfile::factory()->create([
            'user_id' => $recruiter->id,
            'company' => 'Northwind Staffing',
            'job_title' => 'HR Recruiter',
        ]);

        $applicant = User::factory()->applicant()->create([
            'name' => 'Alex Applicant',
            'email' => 'applicant@example.com',
        ]);

        ApplicantProfile::factory()->create([
            'user_id' => $applicant->id,
            'headline' => 'Junior web developer',
        ]);
    }

    private function seedFirstAdministrator(): void
    {
        // Include soft-deleted accounts to prevent creating a second Admin.
        if (User::withTrashed()->where('role', UserRole::Admin->value)->exists()) {
            $this->command?->warn('An administrator already exists. No new administrator was created.');

            return;
        }

        $email = env('SEED_ADMIN_EMAIL');
        $password = env('SEED_ADMIN_PASSWORD');

        if (! $email || ! $password || strlen($password) < 12) {
            $this->command?->warn('No account was created. Set SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD (at least 12 characters) to create the first administrator.');

            return;
        }

        User::factory()->admin()->create([
            'name' => 'Administrator',
            'email' => $email,
            'password' => $password,
        ]);
    }
}