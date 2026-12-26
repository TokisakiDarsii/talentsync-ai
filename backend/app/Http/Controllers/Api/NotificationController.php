<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

// Everybody only ever sees their own notifications. Someone else's id is simply "not found".
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'unread' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $user = $request->user();
        $query = $user->notifications()->orderByDesc('id');

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $page = $query->paginate((int) $request->query('per_page', 10));

        return response()->json([
            'data' => $page->getCollection()->map(fn (DatabaseNotification $n) => $this->shape($n))->values()->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'unread_count' => $user->unreadNotifications()->count(),
            ],
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return response()->json(['data' => $this->shape($notification->refresh())]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['data' => ['updated' => $updated]]);
    }

    /** @return array<string, mixed> */
    private function shape(DatabaseNotification $notification): array
    {
        $content = (array) $notification->data;

        return [
            'id' => $notification->id,
            'type' => (string) ($content['type'] ?? ''),
            'title' => (string) ($content['title'] ?? ''),
            'body' => (string) ($content['body'] ?? ''),
            'data' => (array) ($content['data'] ?? []),
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at->toIso8601String(),
        ];
    }
}