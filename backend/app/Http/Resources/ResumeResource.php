<?php

namespace App\Http\Resources;

use App\Enums\ParseStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Resume */
class ResumeResource extends JsonResource
{
    private const DEFAULTS = [
        'full_name' => '', 'email' => '', 'phone' => '', 'location' => '', 'summary' => '',
        'skills' => [], 'education' => [], 'experience' => [], 'certifications' => [], 'keywords' => [],
    ];

    // Recruiters get the file details only. The resume details they evaluate are the snapshot stored with the application.
    private bool $withExtraction = true;

    public function __construct($resource)
    {
        parent::__construct($resource);
    }

    public function withoutExtraction(): static
    {
        $this->withExtraction = false;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $extraction = $this->extraction;
        $status = $extraction?->status ?? ParseStatus::Pending;

        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'created_at' => $this->created_at->toIso8601String(),
            'parse_status' => $status->value,
            'error' => $status === ParseStatus::Failed ? ($extraction->error ?? 'We could not read text from this file.') : null,
            'verified_at' => $extraction?->verified_at?->toIso8601String(),
            'extraction' => ($this->withExtraction && $status === ParseStatus::Parsed)
                ? array_merge(self::DEFAULTS, $extraction->structured ?? [], ['confidence' => $extraction->confidence])
                : null,
        ];
    }
}