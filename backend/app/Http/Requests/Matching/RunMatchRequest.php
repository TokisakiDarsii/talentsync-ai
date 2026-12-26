<?php

namespace App\Http\Requests\Matching;

use Illuminate\Foundation\Http\FormRequest;

class RunMatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'application_id' => ['nullable', 'integer', 'required_without:job_id', 'prohibits:job_id'],
            'job_id' => ['nullable', 'integer', 'required_without:application_id'],
        ];
    }
}