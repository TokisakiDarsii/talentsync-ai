<?php

namespace App\Models;

use App\Enums\SkillSource;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicantSkill extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'source'];

    protected function casts(): array
    {
        return ['source' => SkillSource::class];
    }

    public function applicantProfile(): BelongsTo
    {
        return $this->belongsTo(ApplicantProfile::class);
    }
}