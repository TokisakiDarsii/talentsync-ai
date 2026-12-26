<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The one reusable email template. The subject, text and button all come from the notification. */
class NotificationMail extends Mailable
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $actionUrl = null,
        public readonly string $actionLabel = 'Open RecruitAI',
    ) {
    }

    public function envelope(): Envelope
    {
        // One line only, so nothing typed into a job title can add a header to the message.
        return new Envelope(subject: trim((string) preg_replace('/\s+/', ' ', $this->title)));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.notification');
    }
}