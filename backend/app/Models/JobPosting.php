<?php

namespace App\Models;

use App\Enums\EducationLevel;
use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Enums\SkillType;
use App\Enums\UserRole;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobPosting extends Model
{
    use HasFactory, SoftDeletes;

    // recruiter_id, status and published_at are set by the application, never from request input.
    protected $fillable = [
        'category_id', 'title', 'description', 'education_level', 'min_experience_years',
        'employment_type', 'location', 'deadline', 'positions',
    ];

    protected function casts(): array
    {
        return [
            'education_level' => EducationLevel::class,
            'employment_type' => EmploymentType::class,
            'status' => JobStatus::class,
            'deadline' => 'date:Y-m-d',
            'published_at' => 'datetime',
        ];
    }

    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recruiter_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(JobCategory::class, 'category_id');
    }

    public function skills(): HasMany
    {
        return $this->hasMany(JobSkill::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', JobStatus::Published->value);
    }

    /** Published and not past its deadline: what applicants can see and apply to. */
    public function scopeOpen(Builder $query): void
    {
        $query->published()->whereDate('deadline', '>=', today()->toDateString());
    }

    /** What this person may see: applicants the open jobs, recruiters their own jobs, admins everything. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            UserRole::Applicant => $query->open(),
            UserRole::Recruiter => $query->where('recruiter_id', $user->id),
            default => null,
        };
    }

    /** Matches the title, the description or any skill name. Wildcards in the term are matched literally. */
    public function scopeSearch(Builder $query, string $term): void
    {
        $like = '%'.Like::escape(mb_substr(trim($term), 0, 100)).'%';

        $query->where(function (Builder $q) use ($like) {
            $q->where('title', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhereHas('skills', fn (Builder $skills) => $skills->where('name', 'like', $like));
        });
    }

    public function isOpen(): bool
    {
        return $this->status === JobStatus::Published && $this->deadline->gte(today());
    }

    /** @return list<string> */
    public function skillNames(SkillType $type): array
    {
        return $this->skills()->where('type', $type->value)->orderBy('id')->pluck('name')->all();
    }
}