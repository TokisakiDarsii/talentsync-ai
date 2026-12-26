<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-battery';

    /** @return array<string, string> */
    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Alex Applicant',
            'email' => 'alex.new@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    public function test_registration_creates_a_signed_in_unverified_applicant(): void
    {
        Notification::fake();

        $this->asSpa()->postJson('/api/register', $this->registration())
            ->assertCreated()
            ->assertJsonPath('data.email', 'alex.new@example.com')
            ->assertJsonPath('data.role', 'applicant')
            ->assertJsonPath('data.email_verified_at', null)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.password');

        $user = User::query()->where('email', 'alex.new@example.com')->firstOrFail();
        $this->assertNotNull($user->applicantProfile);
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.register', 'user_id' => $user->id]);
    }

    public function test_the_role_cannot_be_chosen_at_registration(): void
    {
        $this->asSpa()->postJson('/api/register', $this->registration(['role' => 'admin', 'is_active' => false]))
            ->assertCreated()
            ->assertJsonPath('data.role', 'applicant')
            ->assertJsonPath('data.is_active', true);
    }

    public function test_emails_are_unique_ignoring_case(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->asSpa()->postJson('/api/register', $this->registration(['email' => 'TAKEN@Example.com']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_registration_validates_the_password(): void
    {
        $this->asSpa();

        $this->postJson('/api/register', $this->registration(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->postJson('/api/register', $this->registration(['password_confirmation' => 'something-else-entirely']))
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    public function test_a_user_can_sign_in_with_any_email_case(): void
    {
        $user = User::factory()->recruiter()->create(['email' => 'rita@example.com']);

        $this->asSpa()->postJson('/api/login', ['email' => 'Rita@Example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.role', 'recruiter');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $user->id]);
    }

    public function test_wrong_password_and_unknown_email_look_exactly_the_same(): void
    {
        User::factory()->create(['email' => 'known@example.com']);
        $this->asSpa();

        $wrong = $this->postJson('/api/login', ['email' => 'known@example.com', 'password' => 'nope-nope-nope']);
        $unknown = $this->postJson('/api/login', ['email' => 'ghost@example.com', 'password' => 'nope-nope-nope']);

        $wrong->assertStatus(422);
        $unknown->assertStatus(422);
        $this->assertSame($wrong->json(), $unknown->json());
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed']);
    }

    public function test_the_fifth_wrong_attempt_locks_the_form_with_a_retry_time(): void
    {
        User::factory()->create(['email' => 'lock@example.com']);
        $this->asSpa();
        $bad = ['email' => 'lock@example.com', 'password' => 'bad-password-1'];

        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/login', $bad)->assertStatus(422);
        }

        $fifth = $this->postJson('/api/login', $bad);
        $fifth->assertStatus(429)->assertHeader('Retry-After')->assertJsonStructure(['message', 'retry_after']);
        $this->assertGreaterThan(0, $fifth->json('retry_after'));

        // While locked, even the right password is refused.
        $this->postJson('/api/login', ['email' => 'lock@example.com', 'password' => 'password'])->assertStatus(429);
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.lockout']);
    }

    public function test_deactivated_accounts_cannot_sign_in(): void
    {
        User::factory()->inactive()->create(['email' => 'off@example.com']);

        $this->asSpa()->postJson('/api/login', ['email' => 'off@example.com', 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account has been deactivated. Contact an administrator.');

        $this->assertGuest();
    }

    public function test_sign_in_only_works_from_the_web_application(): void
    {
        User::factory()->create(['email' => 'a@example.com']);

        $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'password'])->assertStatus(400);
    }

    public function test_signing_out_ends_the_session(): void
    {
        $user = User::factory()->create();

        $this->asSpa()->actingAs($user, 'web')->postJson('/api/logout')->assertNoContent();

        $this->assertGuest('web');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'user_id' => $user->id]);
    }

    public function test_the_current_user_endpoint_requires_a_session(): void
    {
        $this->getJson('/api/user')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);

        $user = User::factory()->create();
        $this->actingAs($user, 'web')->getJson('/api/user')
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'role', 'email_verified_at', 'is_active']]);
    }

    public function test_a_deactivated_user_is_signed_out_on_their_next_request(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user, 'web')->getJson('/api/user')
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account has been deactivated. Contact an administrator.');

        $this->assertGuest('web');
    }
}