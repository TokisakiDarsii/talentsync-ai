<?php

namespace Database\Factories;

use App\Enums\Attendance;
use App\Enums\InterviewType;
use App\Enums\ScheduleStatus;
use App\Models\Application;
use App\Models\InterviewSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InterviewSchedule> */
class InterviewScheduleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'application_id' => Application::factory(),
            'recruiter_id' => User::factory()->recruiter(),
            'starts_at' => now()->addDay()->setTime(10, 0),
            'ends_at' => now()->addDay()->setTime(11, 0),
            'type' => InterviewType::Video,
            'instructions' => 'Join through the meeting link sent to your email.',
            'status' => ScheduleStatus::Scheduled,
            'attendance' => Attendance::Pending,
        ];
    }

    public function cancelled(string $reason = 'Rescheduling needed.'): static
    {
        return $this->state(['status' => ScheduleStatus::Cancelled, 'cancel_reason' => $reason]);
    }
}