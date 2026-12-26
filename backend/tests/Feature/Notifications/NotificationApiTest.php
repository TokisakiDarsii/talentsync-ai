<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private function note(User $user, array $overrides = []): DatabaseNotification
    {
        return $user->notifications()->create(array_merge([
            'id' => (string) Str::uuid(),
            'type' => AppNotification::class,
            'data' => ['type' => 'application_submitted', 'title' => 'New application', 'body' => 'Someone applied.', 'data' => ['application_id' => 7]],
            'read_at' => null,
            'created_at' => now(),
        ], $overrides));
    }

    private function content(string $title): array
    {
        return ['type' => 'application_submitted', 'title' => $title, 'body' => 'Body', 'data' => ['application_id' => 7]];
    }

    public function test_guests_cannot_use_notifications(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->postJson('/api/notifications/read-all')->assertUnauthorized();
        $this->patchJson('/api/notifications/'.Str::uuid().'/read')->assertUnauthorized();
    }

    public function test_the_list_has_only_my_notifications_newest_first_with_the_documented_shape(): void
    {
        $user = User::factory()->recruiter()->create();
        $this->note($user, ['created_at' => now()->subHour(), 'data' => $this->content('Older')]);
        $newer = $this->note($user, ['data' => $this->content('Newer')]);
        $this->note(User::factory()->applicant()->create());

        $this->actingAs($user, 'web')->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.title', 'Newer')
            ->assertJsonPath('data.1.title', 'Older')
            ->assertJsonPath('data.0.type', 'application_submitted')
            ->assertJsonPath('data.0.data.application_id', 7)
            ->assertJsonPath('data.0.read_at', null)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.unread_count', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonStructure(['data' => [['id', 'type', 'title', 'body', 'data', 'read_at', 'created_at']], 'meta' => ['current_page', 'last_page', 'per_page', 'total', 'unread_count']]);
    }

    public function test_the_unread_filter_and_the_unread_count(): void
    {
        $user = User::factory()->applicant()->create();
        $this->note($user, ['data' => $this->content('One')]);
        $this->note($user, ['data' => $this->content('Two')]);
        $this->note($user, ['data' => $this->content('Read'), 'read_at' => now()]);

        $this->actingAs($user, 'web')->getJson('/api/notifications?unread=1')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(2, 'data')->assertJsonPath('meta.unread_count', 2);
        $this->getJson('/api/notifications')->assertJsonPath('meta.total', 3)->assertJsonPath('meta.unread_count', 2);
    }

    public function test_the_list_is_paginated_and_the_unread_count_covers_every_page(): void
    {
        $user = User::factory()->applicant()->create();
        foreach (range(1, 5) as $i) {
            $this->note($user, ['created_at' => now()->subMinutes($i), 'data' => $this->content("Note {$i}")]);
        }

        $this->actingAs($user, 'web')->getJson('/api/notifications?per_page=2&page=3')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.unread_count', 5);
    }

    public function test_the_query_is_validated(): void
    {
        $this->actingAs(User::factory()->applicant()->create(), 'web');

        $this->getJson('/api/notifications?per_page=0')->assertStatus(422)->assertJsonValidationErrors(['per_page']);
        $this->getJson('/api/notifications?per_page=51')->assertStatus(422)->assertJsonValidationErrors(['per_page']);
        $this->getJson('/api/notifications?unread=maybe')->assertStatus(422)->assertJsonValidationErrors(['unread']);
    }

    public function test_marking_one_as_read_works_and_is_safe_to_repeat(): void
    {
        $user = User::factory()->applicant()->create();
        $note = $this->note($user);
        $this->actingAs($user, 'web');

        $first = $this->patchJson('/api/notifications/'.$note->id.'/read')->assertOk()->json('data.read_at');
        $this->assertNotNull($first);
        $this->assertSame($first, $this->patchJson('/api/notifications/'.$note->id.'/read')->assertOk()->json('data.read_at'));
        $this->getJson('/api/notifications')->assertJsonPath('meta.unread_count', 0);
    }

    public function test_somebody_elses_notification_is_not_found(): void
    {
        $theirs = $this->note(User::factory()->applicant()->create());

        $this->actingAs(User::factory()->applicant()->create(), 'web')->patchJson('/api/notifications/'.$theirs->id.'/read')->assertNotFound();
        $this->patchJson('/api/notifications/not-a-uuid/read')->assertNotFound();
        $this->patchJson('/api/notifications/'.Str::uuid().'/read')->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_read_all_only_touches_my_notifications(): void
    {
        $mine = User::factory()->applicant()->create();
        $other = User::factory()->applicant()->create();
        foreach (range(1, 3) as $_) {
            $this->note($mine);
        }
        foreach (range(1, 2) as $_) {
            $this->note($other);
        }

        $this->actingAs($mine, 'web')->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('data.updated', 3);
        $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('data.updated', 0);

        $this->assertSame(2, $other->unreadNotifications()->count());
        $this->assertSame(0, $mine->unreadNotifications()->count());
    }

    public function test_an_admin_simply_has_an_empty_list(): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'web')->getJson('/api/notifications')
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }
}