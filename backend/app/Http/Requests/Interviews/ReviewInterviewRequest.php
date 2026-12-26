<?php

namespace App\Http\Requests\Interviews;

use Illuminate\Foundation\Http\FormRequest;

class ReviewInterviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $comment = $this->input('comment');
        $this->merge(['comment' => is_string($comment) ? trim($comment) : $comment]);
    }

    public function rules(): array
    {
        return ['comment' => ['nullable', 'string', 'max:1000']];
    }

    public function messages(): array
    {
        return ['comment.max' => 'The comment may not be greater than 1000 characters.'];
    }
}