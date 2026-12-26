<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * One notification type for the whole application. It is stored in the notifications table and also broadcast on the
 * person's private channel for live updates. Email is sent separately, through the email log, so it can be retried.
 */
class AppNotification extends Notification
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public readonly string $type,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
    ) {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /** @return array{type: string, title: string, body: string, data: array<string, mixed>} */
    public function toArray(object $notifiable): array
    {
        return ['type' => $this->type, 'title' => $this->title, 'body' => $this->body, 'data' => $this->data];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable) + ['read_at' => null, 'created_at' => now()->toIso8601String()]);
    }

    // Laravel puts this in the broadcast payload as "type", so the browser receives the same type names as the API.
    public function broadcastType(): string
    {
        return $this->type;
    }
}