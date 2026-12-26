<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use Illuminate\Support\Facades\Auth;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::prefix('api/_test')->middleware(['api', 'auth:sanctum', 'active'])->group(function () {
            Route::get('/anyone', fn () => ['ok' => true]);
            Route::get('/staff', fn () => ['ok' => true])->middleware('role:admin,recruiter');
            Route::get('/admin', fn () => ['ok' => true])->middleware('role:admin');
        });
    }

    public function test_signed_out_visitors_get_a_401(): void
    {
        $this->getJson('/api/_test/anyone')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_applicants_cannot_reach_staff_routes(): void
    {
        $this->actingAs(User::factory()->applicant()->create(), 'web')
            ->getJson('/api/_test/staff')
            ->assertForbidden()
            ->assertJsonPath('message', 'This action is unauthorized.');
    }

    public function test_recruiters_and_admins_can_reach_staff_routes(): void
    {
        $this->actingAs(User::factory()->recruiter()->create(), 'web')->getJson('/api/_test/staff')->assertOk();
        $this->actingAs(User::factory()->admin()->create(), 'web')->getJson('/api/_test/staff')->assertOk();
    }

    public function test_only_admins_can_reach_admin_routes(): void
    {
        $recruiter = User::factory()->recruiter()->create();

        Auth::forgetGuards();

        $this->actingAs($recruiter, 'web')
            ->getJson('/api/_test/admin')
            ->assertForbidden();

        $admin = User::factory()->admin()->create();

        Auth::forgetGuards();

        $this->actingAs($admin, 'web')
            ->getJson('/api/_test/admin')
            ->assertOk();
    }
}