<?php

namespace App\Http\Requests\Jobs;

use App\Enums\EducationLevel;
use App\Enums\EmploymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Used for both creating and updating a job. Who may do it is decided by the policy in the controller.
class JobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => $this->cleanText('title'),
            'location' => $this->cleanText('location'),
            'description' => $this->cleanText('description'),
            'required_skills' => $this->cleanSkills('required_skills'),
            'preferred_skills' => $this->cleanSkills('preferred_skills'),
        ]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'category_id' => [
                'required', 'integer',
                Rule::exists('job_categories', 'id')->where(fn ($q) => $q->where('is_active', true)->whereNull('deleted_at')),
            ],
            'description' => ['required', 'string', 'min:20', 'max:10000'],
            'required_skills' => ['required', 'array', 'min:1', 'max:30'],
            'required_skills.*' => ['required', 'string', 'max:80'],
            'preferred_skills' => ['nullable', 'array', 'max:30'],
            'preferred_skills.*' => ['required', 'string', 'max:80'],
            'education_level' => ['required', Rule::enum(EducationLevel::class)],
            'min_experience_years' => ['required', 'integer', 'between:0,50'],
            'employment_type' => ['required', Rule::enum(EmploymentType::class)],
            'location' => ['required', 'string', 'max:100'],
            'deadline' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'positions' => ['required', 'integer', 'between:1,1000'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $required = array_map(fn ($s) => mb_strtolower((string) $s), array_filter((array) $this->input('required_skills'), 'is_string'));

            foreach (array_filter((array) $this->input('preferred_skills'), 'is_string') as $skill) {
                if (in_array(mb_strtolower($skill), $required, true)) {
                    $validator->errors()->add('preferred_skills', 'A skill cannot be both required and preferred.');
                    break;
                }
            }
        }];
    }

    /** @return array<string, mixed> The job columns (skills are handled separately). */
    public function jobAttributes(): array
    {
        return Arr::except($this->validated(), ['required_skills', 'preferred_skills']);
    }

    private function cleanText(string $key): mixed
    {
        $value = $this->input($key);

        return is_string($value) ? trim($value) : $value;
    }

    // Trims, collapses spaces, drops blanks and removes duplicates ignoring case. Non-strings are left for validation to reject.
    private function cleanSkills(string $key): mixed
    {
        $value = $this->input($key);

        if (! is_array($value)) {
            return $value;
        }

        $seen = [];
        $clean = [];

        foreach ($value as $skill) {
            // Ignore empty values converted to null by Laravel
            if ($skill === null) {
                continue;
            }

            // Keep other invalid types for validation to reject
            if (! is_string($skill)) {
                $clean[] = $skill;
                continue;
            }

            $skill = trim((string) preg_replace('/\s+/', ' ', $skill));

            $id = mb_strtolower($skill);

            if ($skill === '' || isset($seen[$id])) {
                continue;
            }

            $seen[$id] = true;
            $clean[] = $skill;
        }

        return $clean;
    }
}