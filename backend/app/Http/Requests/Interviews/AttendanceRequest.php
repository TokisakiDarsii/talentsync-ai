<?php

namespace App\Http\Requests\Interviews;

use App\Enums\Attendance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['attendance' => ['required', Rule::enum(Attendance::class)]];
    }

    public function messages(): array
    {
        return ['attendance.required' => 'The selected attendance is invalid.', 'attendance.enum' => 'The selected attendance is invalid.'];
    }
}