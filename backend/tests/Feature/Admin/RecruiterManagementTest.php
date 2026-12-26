<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RecruiterManagementTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'recruiter-temp-password';

    private function recruiterData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Recruiter',
            'email' => 'new.recruiter@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'company' => 'Example Company',
            'job_title' => 'HR Recruiter',
        ], $overrides);
    }

    public function test_admin_can_create_a_recruiter_account(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();

        $this->asSpa()
            ->actingAs($admin, 'web')
            ->postJson('/api/admin/recruiters', $this->recruiterData())
            ->assertCreated()
            ->assertJsonPath('data.name', 'New Recruiter')
            ->assertJsonPath('data.email', 'new.recruiter@example.com')
            ->assertJsonPath('data.role', 'recruiter')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.email_verified_at', null)
            ->assertJsonMissingPath('data.password');

        $recruiter = User::query()
            ->where('email', 'new.recruiter@example.com')
            ->firstOrFail();

        $this->assertTrue($recruiter->isRecruiter());
        $this->assertTrue($recruiter->is_active);
        $this->assertNull($recruiter->email_verified_at);

        $this->assertDatabaseHas('recruiter_profiles', [
            'user_id' => $recruiter->id,
            'company' => 'Example Company',
            'job_title' => 'HR Recruiter',
        ]);

        Notification::assertSentTo($recruiter, VerifyEmail::class);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.recruiter_created',
            'user_id' => $admin->id,
            'auditable_id' => $recruiter->id,
        ]);
    }

    public function test_recruiter_cannot_create_another_recruiter(): void
    {
        $recruiter = User::factory()->recruiter()->create();

        $this->asSpa()
            ->actingAs($recruiter, 'web')
            ->postJson('/api/admin/recruiters', $this->recruiterData())
            ->assertForbidden();

        $this->assertDatabaseMissing('users', [
            'email' => 'new.recruiter@example.com',
        ]);
    }

    public function test_applicant_cannot_create_a_recruiter(): void
    {
        $applicant = User::factory()->applicant()->create();

        $this->asSpa()
            ->actingAs($applicant, 'web')
            ->postJson('/api/admin/recruiters', $this->recruiterData())
            ->assertForbidden();

        $this->assertDatabaseMissing('users', [
            'email' => 'new.recruiter@example.com',
        ]);
    }

    public function test_guest_cannot_create_a_recruiter(): void
    {
        $this->asSpa()
            ->postJson('/api/admin/recruiters', $this->recruiterData())
            ->assertUnauthorized();

        $this->assertDatabaseMissing('users', [
            'email' => 'new.recruiter@example.com',
        ]);
    }

    public function test_admin_cannot_assign_admin_role_through_recruiter_creation(): void
    {
        $admin = User::factory()->admin()->create();

        $this->asSpa()
            ->actingAs($admin, 'web')
            ->postJson('/api/admin/recruiters', $this->recruiterData([
                'role' => 'admin',
                'is_active' => false,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.role', 'recruiter')
            ->assertJsonPath('data.is_active', true);

        $user = User::query()
            ->where('email', 'new.recruiter@example.com')
            ->firstOrFail();

        $this->assertTrue($user->isRecruiter());
        $this->assertTrue($user->is_active);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        User::factory()->create([
            'email' => 'new.recruiter@example.com',
        ]);

        $this->asSpa()
            ->actingAs($admin, 'web')
            ->postJson('/api/admin/recruiters', $this->recruiterData())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_invalid_recruiter_data_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->asSpa()
            ->actingAs($admin, 'web')
            ->postJson('/api/admin/recruiters', $this->recruiterData([
                'name' => '',
                'email' => 'not-an-email',
                'password' => 'short',
                'password_confirmation' => 'different-password',
                'company' => str_repeat('A', 101),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name',
                'email',
                'password',
                'company',
            ]);
    }
}