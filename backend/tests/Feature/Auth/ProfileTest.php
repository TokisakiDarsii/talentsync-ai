<?php

namespace Tests\Feature\Auth;

use App\Models\ApplicantProfile;
use App\Models\RecruiterProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

public function test_each_role_gets_its_own_profile_fields(): void
{
    $applicant = User::factory()->applicant()->create();

    Auth::forgetGuards();

    $a = $this->actingAs($applicant, 'web')
        ->getJson('/api/profile')
        ->assertOk()
        ->json('data.profile');

    $recruiter = User::factory()->recruiter()->create();

    Auth::forgetGuards();

    $r = $this->actingAs($recruiter, 'web')
        ->getJson('/api/profile')
        ->assertOk()
        ->json('data.profile');

    $admin = User::factory()->admin()->create();

    Auth::forgetGuards();

    $d = $this->actingAs($admin, 'web')
        ->getJson('/api/profile')
        ->assertOk()
        ->json('data.profile');

    $this->assertSame(
        ['phone', 'location', 'headline'],
        array_keys($a)
    );

    $this->assertSame(
        ['phone', 'location', 'company', 'job_title'],
        array_keys($r)
    );

    $this->assertSame(
        ['phone', 'location'],
        array_keys($d)
    );
}

    public function test_an_applicant_can_update_their_details(): void
    {
        $user = User::factory()->applicant()->create();
        ApplicantProfile::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user, 'web')->putJson('/api/profile', [
            'name' => 'Alex New',
            'phone' => '+63 917 123 4567',
            'location' => 'Cebu',
            'headline' => 'QA analyst',
            'company' => 'Ignored Inc',
        ])->assertOk()
            ->assertJsonPath('data.user.name', 'Alex New')
            ->assertJsonPath('data.profile.headline', 'QA analyst');

        $user->refresh();
        $this->assertSame('Cebu', $user->location);
        $this->assertSame('QA analyst', $user->applicantProfile->headline);
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.updated', 'user_id' => $user->id]);
    }

    public function test_a_recruiter_can_update_company_details(): void
    {
        $user = User::factory()->recruiter()->create();
        RecruiterProfile::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user, 'web')->putJson('/api/profile', [
            'name' => $user->name,
            'company' => 'Northwind Staffing',
            'job_title' => 'Head of Talent',
        ])->assertOk()->assertJsonPath('data.profile.company', 'Northwind Staffing');

        $this->assertSame('Head of Talent', $user->fresh()->recruiterProfile->job_title);
    }

    public function test_a_profile_row_is_created_when_it_is_missing(): void
    {
        $user = User::factory()->recruiter()->create();

        $this->actingAs($user, 'web')->putJson('/api/profile', ['name' => 'Rita', 'company' => 'Acme'])->assertOk();

        $this->assertSame('Acme', $user->fresh()->recruiterProfile->company);
    }

    public function test_the_details_are_validated(): void
    {
        $user = User::factory()->applicant()->create();

        $this->actingAs($user, 'web')->putJson('/api/profile', ['name' => '', 'phone' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'phone']);
    }

    public function test_the_password_can_be_changed_with_the_current_one(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->putJson('/api/profile/password', [
            'current_password' => 'password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_changed', 'user_id' => $user->id]);
    }

    public function test_a_wrong_current_password_is_refused(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->putJson('/api/profile/password', [
            'current_password' => 'not-my-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_the_new_password_must_differ_and_match_its_confirmation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        $this->putJson('/api/profile/password', ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->putJson('/api/profile/password', ['current_password' => 'password', 'password' => 'new-password-123', 'password_confirmation' => 'different-123'])
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
    }
}