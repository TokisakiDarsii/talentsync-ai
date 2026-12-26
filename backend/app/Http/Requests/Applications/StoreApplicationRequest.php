<?php

namespace App\Http\Requests\Applications;

use Illuminate\Foundation\Http\FormRequest;

class StoreApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $letter = $this->input('cover_letter');
        $this->merge(['cover_letter' => is_string($letter) ? trim($letter) : $letter]);
    }

    public function rules(): array
    {
        return [
            'job_id' => ['required', 'integer'],
            'resume_id' => ['required', 'integer'],
            'cover_letter' => ['nullable', 'string', 'max:1000'],
        ];
    }
}