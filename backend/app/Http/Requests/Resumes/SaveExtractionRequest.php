<?php

namespace App\Http\Requests\Resumes;

use Illuminate\Foundation\Http\FormRequest;

class SaveExtractionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rows = fn ($value) => is_array($value)
            ? array_values(array_filter($value, fn ($row) => is_array($row)
                && array_filter($row, fn ($cell) => is_scalar($cell) && trim((string) $cell) !== '') !== []))
            : $value;

        $list = fn ($value) => is_array($value)
            ? array_values(array_filter(
                array_map(fn ($item) => is_string($item) ? trim($item) : $item, $value),
                fn ($item) => $item !== '' && $item !== null,
            ))
            : $value;

        $this->merge([
            'education' => $rows($this->input('education', [])),
            'experience' => $rows($this->input('experience', [])),
            'skills' => $list($this->input('skills', [])),
            'certifications' => $list($this->input('certifications', [])),
            'keywords' => $list($this->input('keywords', [])),
        ]);
    }

    public function rules(): array
    {
        return [
            'full_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'location' => ['nullable', 'string', 'max:100'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'skills' => ['nullable', 'array', 'max:60'],
            'skills.*' => ['string', 'max:60'],
            'education' => ['nullable', 'array', 'max:15'],
            'education.*.institution' => ['nullable', 'string', 'max:150'],
            'education.*.degree' => ['nullable', 'string', 'max:150'],
            'education.*.field' => ['nullable', 'string', 'max:150'],
            'education.*.year' => ['nullable', 'string', 'max:20'],
            'experience' => ['nullable', 'array', 'max:20'],
            'experience.*.company' => ['nullable', 'string', 'max:150'],
            'experience.*.title' => ['nullable', 'string', 'max:150'],
            'experience.*.period' => ['nullable', 'string', 'max:40'],
            'experience.*.description' => ['nullable', 'string', 'max:1500'],
            'certifications' => ['nullable', 'array', 'max:30'],
            'certifications.*' => ['string', 'max:100'],
            'keywords' => ['nullable', 'array', 'max:40'],
            'keywords.*' => ['string', 'max:60'],
        ];
    }

    public function messages(): array
    {
        return ['email.email' => 'Enter a valid email address.'];
    }

    /** @return array<string, mixed> The cleaned details to store. Anything that was not validated (for example a "role" key) is left out. */
    public function extraction(): array
    {
        $v = $this->validated();
        $text = fn (mixed $value) => trim((string) ($value ?? ''));

        return [
            'full_name' => $text($v['full_name'] ?? null),
            'email' => mb_strtolower($text($v['email'] ?? null)),
            'phone' => $text($v['phone'] ?? null),
            'location' => $text($v['location'] ?? null),
            'summary' => $text($v['summary'] ?? null),
            'skills' => $this->unique($v['skills'] ?? []),
            'education' => array_map(fn (array $e) => [
                'institution' => $text($e['institution'] ?? null),
                'degree' => $text($e['degree'] ?? null),
                'field' => $text($e['field'] ?? null),
                'year' => $text($e['year'] ?? null),
            ], $v['education'] ?? []),
            'experience' => array_map(fn (array $e) => [
                'company' => $text($e['company'] ?? null),
                'title' => $text($e['title'] ?? null),
                'period' => $text($e['period'] ?? null),
                'description' => $text($e['description'] ?? null),
            ], $v['experience'] ?? []),
            'certifications' => $this->unique($v['certifications'] ?? []),
            'keywords' => $this->unique($v['keywords'] ?? []),
        ];
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private function unique(array $items): array
    {
        $seen = [];
        $out = [];

        foreach ($items as $item) {
            $key = mb_strtolower($item);
            if ($item === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $item;
        }

        return $out;
    }
}