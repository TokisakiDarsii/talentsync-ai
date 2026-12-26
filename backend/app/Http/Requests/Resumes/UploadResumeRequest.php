<?php

namespace App\Http\Requests\Resumes;

use App\Models\SystemSetting;
use App\Services\Resumes\ResumeFileInspector;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class UploadResumeRequest extends FormRequest
{
    /** @var array{type?: string, extension?: string} */
    private array $inspected = [];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['file' => ['bail', 'required', 'file']];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Choose a file to upload.',
            'file.file' => 'The file could not be uploaded. Check its size and try again.',
            'file.uploaded' => 'The file must be '.$this->maxMegabytes().' MB or smaller.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $file = $this->file('file');

            if (! $file instanceof UploadedFile || ! $file->isValid() || $validator->errors()->isNotEmpty()) {
                return;
            }

            $fail = fn (string $message) => $validator->errors()->add('file', $message);
            $extension = strtolower($file->getClientOriginalExtension());

            if (! in_array($extension, ['pdf', 'docx'], true)) {
                $fail('Only PDF and DOCX files are accepted.');

                return;
            }
            if ($file->getSize() === 0) {
                $fail('This file is empty.');

                return;
            }
            if ($file->getSize() > $this->maxKilobytes() * 1024) {
                $fail('The file must be '.$this->maxMegabytes().' MB or smaller.');

                return;
            }

            $result = app(ResumeFileInspector::class)->inspect((string) $file->getRealPath(), $file->getClientOriginalName());

            if (isset($result['error'])) {
                $fail('This file looks damaged or is not a real PDF or Word document.');

                return;
            }

            $this->inspected = $result;
        }];
    }

    /** @return array{type: string, extension: string} */
    public function inspected(): array
    {
        return $this->inspected;
    }

    private function maxKilobytes(): int
    {
        return min(10240, max(1, (int) SystemSetting::get('uploads.max_resume_kb', 5120)));
    }

    private function maxMegabytes(): string
    {
        return rtrim(rtrim(number_format($this->maxKilobytes() / 1024, 1), '0'), '.');
    }
}