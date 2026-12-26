<?php

namespace App\Http\Requests\Auth;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+()\-\s]{7,20}$/'],
            'location' => ['nullable', 'string', 'max:100'],
        ];

        // Only the fields that belong to the person's own role are accepted. Everything else is ignored.
        return $rules + match ($this->user()->role) {
            UserRole::Applicant => ['headline' => ['nullable', 'string', 'max:120']],
            UserRole::Recruiter => [
                'company' => ['nullable', 'string', 'max:100'],
                'job_title' => ['nullable', 'string', 'max:100'],
            ],
            default => [],
        };
    }
}