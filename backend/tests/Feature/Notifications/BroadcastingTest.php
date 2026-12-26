<?php

namespace Tests\Feature\Notifications;

use App\Broadcasting\UserChannel;
use App\Models\User;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BroadcastingTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_notification_is_broadcast_on_the_recipients_private_channel(): void
    {
        Event::fake([BroadcastNotificationCreated::class]);
        $user = User::factory()->applicant()->create();

        $id = app(Notifier::class)->send($user, 'application_received', 'Application received', 'We received it.', ['application_id' => 5]);

        Event::assertDispatched(BroadcastNotificationCreated::class, function (BroadcastNotificationCreated $event) use ($user, $id) {
            $payload = $event->broadcastWith();

            return $event->notification->id === $id
                && $event->broadcastOn()[0]->name === 'private-App.Models.User.'.$user->id
                && $payload['type'] === 'application_received'
                && $payload['title'] === 'Application received'
                && $payload['data']['application_id'] === 5
                && $payload['id'] === $id;
        });
        $this->assertDatabaseHas('notifications', ['id' => $id]);
    }

    public function test_only_the_owner_may_join_their_private_channel(): void
    {
        $user = User::factory()->applicant()->create();
        $other = User::factory()->recruiter()->create();

        $this->assertTrue((new UserChannel())->join($user, (string) $user->id));
        $this->assertTrue((new UserChannel())->join($user, $user->id));
        $this->assertFalse((new UserChannel())->join($user, (string) $other->id));
    }

    public function test_the_channel_authorisation_route_exists_and_needs_a_signed_in_active_user(): void
    {
        $route = collect(Route::getRoutes())->first(fn ($r) => $r->uri() === 'api/broadcasting/auth');

        $this->assertNotNull($route, 'POST /api/broadcasting/auth is not registered');
        $this->assertContains('auth:sanctum', $route->gatherMiddleware());
        $this->assertContains('active', $route->gatherMiddleware());
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-App.Models.User.1'])->assertUnauthorized();
    }
}