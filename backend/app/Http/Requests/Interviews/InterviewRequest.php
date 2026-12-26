<?php

namespace App\Http\Requests\Interviews;

use App\Enums\InterviewType;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Throwable;

// Used to schedule (POST) and to reschedule (PUT). Who may do it is decided by the scheduler, which checks ownership.
class InterviewRequest extends FormRequest
{
    private const FORMAT = 'Y-m-d\TH:i';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $text = $this->input('instructions');
        $this->merge(['instructions' => is_string($text) ? trim($text) : $text]);
    }

    public function rules(): array
    {
        $rules = [
            'start' => ['required', 'date_format:Y-m-d\TH:i'],
            'end' => ['required', 'date_format:Y-m-d\TH:i'],
            'type' => ['required', Rule::enum(InterviewType::class)],
            'instructions' => ['nullable', 'string', 'max:1000'],
        ];

        if ($this->isMethod('POST')) {
            $rules['application_id'] = ['required', 'integer'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'start.required' => 'The start must be a valid date and time.',
            'start.date_format' => 'The start must be a valid date and time.',
            'end.required' => 'The end must be a valid date and time.',
            'end.date_format' => 'The end must be a valid date and time.',
            'type.required' => 'The selected type is invalid.',
            'type.enum' => 'The selected type is invalid.',
            'instructions.max' => 'The instructions may not be greater than 1000 characters.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['start', 'end'])) {
                return;
            }

            $start = $this->parse((string) $this->input('start'));
            $end = $this->parse((string) $this->input('end'));

            if ($start === null) {
                $validator->errors()->add('start', 'The start must be a valid date and time.');
            } elseif ($start->lessThanOrEqualTo(now())) {
                $validator->errors()->add('start', 'The interview must start in the future.');
            }

            if ($end === null) {
                $validator->errors()->add('end', 'The end must be a valid date and time.');
            } elseif ($start !== null) {
                if (! $start->isSameDay($end)) {
                    $validator->errors()->add('end', 'The interview must end on the day it starts.');
                } elseif ($end->lessThanOrEqualTo($start)) {
                    $validator->errors()->add('end', 'The end must be after the start.');
                } elseif (($end->getTimestamp() - $start->getTimestamp()) > 480 * 60) {
                    $validator->errors()->add('end', 'An interview can last at most 8 hours.');
                }
            }
        }];
    }

    public function startAt(): Carbon
    {
        return $this->parse((string) $this->validated('start'));
    }

    public function endAt(): Carbon
    {
        return $this->parse((string) $this->validated('end'));
    }

    // Local wall-clock time in the application timezone. A date that does not exist (such as 31 February) is refused.
    private function parse(string $value): ?Carbon
    {
        try {
            $date = Carbon::createFromFormat('!'.self::FORMAT, $value, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }

        return $date !== false && $date->format(self::FORMAT) === $value ? $date : null;
    }
}