<?php

namespace App\Http\Requests\Matching;

use App\Enums\MatchLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OverrideMatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('reason');
        $this->merge(['reason' => is_string($reason) ? trim($reason) : $reason]);
    }

    public function rules(): array
    {
        return [
            'level' => ['required', Rule::enum(MatchLevel::class)],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'level.required' => 'Choose your assessment.',
            'reason.required' => 'Explain your reasoning.',
        ];
    }
}