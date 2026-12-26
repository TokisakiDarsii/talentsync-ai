<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_answer_is_the_same_for_registered_and_unknown_emails(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@example.com']);

        $known = $this->postJson('/api/forgot-password', ['email' => 'known@example.com']);
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'ghost@example.com']);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame($known->json(), $unknown->json());
        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_the_reset_link_opens_the_react_page(): void
    {
        config(['recruitai.frontend_url' => 'http://localhost:5173']);
        Notification::fake();
        $user = User::factory()->create(['email' => 'link@example.com']);

        $this->postJson('/api/forgot-password', ['email' => 'link@example.com'])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, 'http://localhost:5173/reset-password/'.$notification->token)
                && str_contains($url, 'email='.urlencode('link@example.com'));
        });
    }

    public function test_a_valid_token_sets_the_new_password(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.com']);
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'reset@example.com',
            'password' => 'a-brand-new-pass',
            'password_confirmation' => 'a-brand-new-pass',
        ])->assertOk();

        $this->assertTrue(Hash::check('a-brand-new-pass', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset', 'user_id' => $user->id]);
    }

    public function test_an_invalid_or_used_token_is_refused_the_way_the_frontend_expects(): void
    {
        User::factory()->create(['email' => 'reset@example.com']);

        $this->postJson('/api/reset-password', [
            'token' => 'not-a-real-token',
            'email' => 'reset@example.com',
            'password' => 'a-brand-new-pass',
            'password_confirmation' => 'a-brand-new-pass',
        ])->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'This password reset link is invalid or has expired.');
    }

    public function test_a_token_cannot_be_used_twice(): void
    {
        $user = User::factory()->create(['email' => 'once@example.com']);
        $token = Password::createToken($user);
        $payload = [
            'token' => $token,
            'email' => 'once@example.com',
            'password' => 'a-brand-new-pass',
            'password_confirmation' => 'a-brand-new-pass',
        ];

        $this->postJson('/api/reset-password', $payload)->assertOk();
        $this->postJson('/api/reset-password', $payload)->assertStatus(422);
    }

    public function test_the_new_password_must_be_valid(): void
    {
        $user = User::factory()->create(['email' => 'weak@example.com']);

        $this->postJson('/api/reset-password', [
            'token' => Password::createToken($user),
            'email' => 'weak@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);
    }
}