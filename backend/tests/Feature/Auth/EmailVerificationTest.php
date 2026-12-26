<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['recruitai.frontend_url' => 'http://localhost:5173']);
    }

    private function link(User $user, ?string $hash = null): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => $hash ?? sha1($user->email),
        ]);
    }

    public function test_the_signed_link_verifies_the_email_and_returns_to_the_app(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->link($user))->assertRedirect('http://localhost:5173/login?verified=1');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.email_verified', 'user_id' => $user->id]);
    }

    public function test_a_link_for_a_different_email_does_not_verify(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->link($user, sha1('someone-else@example.com')))
            ->assertRedirect('http://localhost:5173/login?verified=invalid');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_tampered_link_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->link($user).'x')->assertRedirect('http://localhost:5173/login?verified=expired');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_link_can_be_resent_until_the_email_is_verified(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user, 'web')->postJson('/api/email/verification-notification')->assertStatus(202);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_nothing_is_sent_when_the_email_is_already_verified(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->postJson('/api/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('message', 'Your email is already verified.');

        Notification::assertNothingSent();
    }
}