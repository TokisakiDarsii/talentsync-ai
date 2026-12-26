<?php

namespace App\Http\Requests\Interviews;

use App\Services\Interviews\InterviewSettings;
use Illuminate\Foundation\Http\FormRequest;

class AnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $answer = $this->input('answer');
        $this->merge(['answer' => is_string($answer) ? trim($answer) : $answer]);
    }

    public function rules(): array
    {
        return [
            'question_id' => ['required', 'integer'],
            'answer' => ['required', 'string', 'max:'.InterviewSettings::maxAnswerChars()],
        ];
    }

    public function messages(): array
    {
        return [
            'answer.required' => 'Write an answer before continuing.',
            'answer.max' => 'Answers can be at most '.InterviewSettings::maxAnswerChars().' characters.',
        ];
    }
}