<?php

namespace App\Http\Requests\Applications;

use Illuminate\Foundation\Http\FormRequest;

class StoreNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $body = $this->input('body');
        $this->merge(['body' => is_string($body) ? trim($body) : $body]);
    }

    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:1000']];
    }
}