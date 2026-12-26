<?php

namespace App\Models;

use App\Enums\MatchLevel;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateMatchScore extends Model
{
    use HasFactory;

    protected $fillable = [
        'status', 'overall', 'level', 'criteria', 'matching_skills', 'missing_skills', 'preferred_matching',
        'preferred_missing', 'analysis', 'explanation', 'weights', 'model', 'error', 'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'level' => MatchLevel::class,
            'override_level' => MatchLevel::class,
            'criteria' => 'array',
            'matching_skills' => 'array',
            'missing_skills' => 'array',
            'preferred_matching' => 'array',
            'preferred_missing' => 'array',
            'analysis' => 'array',
            'weights' => 'array',
            'generated_at' => 'datetime',
            'overridden_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function overriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'overridden_by');
    }
}