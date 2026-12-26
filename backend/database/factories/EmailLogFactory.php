<?php

namespace Database\Factories;

use App\Enums\EmailStatus;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EmailLog> */
class EmailLogFactory extends Factory
{
    protected $model = EmailLog::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'to_email' => fake()->safeEmail(),
            'mailable' => 'NotificationMail',
            'subject' => fake()->sentence(4),
            'status' => EmailStatus::Queued,
            'attempts' => 0,
            'error' => null,
            'notification_id' => null,
            'sent_at' => null,
        ];
    }

    public function failed(): static
    {
        return $this->state(['status' => EmailStatus::Failed, 'attempts' => 4, 'error' => 'Could not connect to the mail server.']);
    }
}