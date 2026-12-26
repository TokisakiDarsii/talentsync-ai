<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_deactivating_blocks_the_account_and_revokes_api_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('test');
        $this->assertSame(1, $user->tokens()->count());

        $user->deactivate();

        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_an_account_can_be_activated_again(): void
    {
        $user = User::factory()->inactive()->create();

        $user->activate();

        $this->assertTrue($user->fresh()->is_active);
    }
}