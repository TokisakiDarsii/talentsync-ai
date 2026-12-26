<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewEvaluation extends Model
{
    use HasFactory;

    protected $fillable = ['model', 'overall', 'criteria', 'answers', 'strengths', 'concerns', 'suggestions', 'disclaimer', 'generated_at'];

    protected function casts(): array
    {
        return [
            'overall' => 'float',
            'criteria' => 'array',
            'answers' => 'array',
            'strengths' => 'array',
            'concerns' => 'array',
            'suggestions' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(InterviewSession::class, 'interview_session_id');
    }
}