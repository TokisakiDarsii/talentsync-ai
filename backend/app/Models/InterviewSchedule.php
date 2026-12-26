<?php

namespace App\Models;

use App\Enums\Attendance;
use App\Enums\InterviewType;
use App\Enums\ScheduleStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewSchedule extends Model
{
    use HasFactory;

    // Times are local wall-clock values in the application timezone (Asia/Manila), serialised as YYYY-MM-DDTHH:mm.
    protected $fillable = ['starts_at', 'ends_at', 'type', 'instructions'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime:Y-m-d\TH:i',
            'ends_at' => 'datetime:Y-m-d\TH:i',
            'reminded_24h_at' => 'datetime',
            'reminded_1h_at' => 'datetime',
            'type' => InterviewType::class,
            'status' => ScheduleStatus::class,
            'attendance' => Attendance::class,
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recruiter_id');
    }

    /** Recruiters see the interviews they scheduled, applicants the interviews of their own applications. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::Recruiter => $query->where('recruiter_id', $user->id),
            UserRole::Applicant => $query->whereHas('application.applicantProfile', fn (Builder $q) => $q->where('user_id', $user->id)),
            default => $query->whereRaw('1 = 0'),
        };
    }
}