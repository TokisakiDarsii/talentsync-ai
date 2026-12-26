<?php

namespace App\Models;

use App\Enums\ParseStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResumeExtraction extends Model
{
    use HasFactory;

    protected $fillable = ['status', 'raw_text', 'structured', 'confidence', 'model', 'error', 'parsed_at', 'verified_at'];

    // The raw text can be large and personal; it is never part of an API response.
    protected $hidden = ['raw_text'];

    protected function casts(): array
    {
        return [
            'status' => ParseStatus::class,
            'structured' => 'array',
            'confidence' => 'float',
            'parsed_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }
}