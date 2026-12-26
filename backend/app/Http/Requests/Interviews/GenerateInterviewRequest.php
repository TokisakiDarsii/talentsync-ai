<?php

namespace App\Http\Requests\Interviews;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class GenerateInterviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'application_id' => ['required', 'integer'],
            'technical_count' => ['required', 'integer', 'between:0,6'],
            'behavioral_count' => ['required', 'integer', 'between:0,6'],
        ];
    }

    public function messages(): array
    {
        return [
            'technical_count.*' => 'Technical questions must be a whole number from 0 to 6.',
            'behavioral_count.*' => 'Behavioral questions must be a whole number from 0 to 6.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['technical_count', 'behavioral_count'])) {
                return;
            }

            $total = (int) $this->input('technical_count') + (int) $this->input('behavioral_count');
            if ($total < 1 || $total > 8) {
                $validator->errors()->add('total', 'Choose between 1 and 8 questions in total.');
            }
        }];
    }
}