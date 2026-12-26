<?php

namespace Tests\Feature;

use Tests\TestCase;

use Illuminate\Foundation\Testing\RefreshDatabase;

class ApiErrorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_api_routes_return_a_plain_json_404(): void
    {
        $this->getJson('/api/does-not-exist')->assertNotFound()->assertExactJson(['message' => 'Not found.']);
    }

    public function test_validation_errors_use_the_documented_shape(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['email', 'password']]);
    }

    public function test_the_csrf_cookie_route_is_available(): void
    {
        $this->get('/sanctum/csrf-cookie')->assertNoContent();
    }
}