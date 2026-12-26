<?php

namespace App\Http\Requests\Interviews;

use Illuminate\Foundation\Http\FormRequest;

class CancelInterviewRequest extends FormRequest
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
        return ['reason' => ['nullable', 'string', 'max:300']];
    }

    public function messages(): array
    {
        return ['reason.max' => 'The reason may not be greater than 300 characters.'];
    }
}