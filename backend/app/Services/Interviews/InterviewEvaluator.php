<?php

namespace App\Services\Interviews;

use App\Enums\QuestionKind;
use App\Models\InterviewQuestion;
use App\Models\InterviewSession;
use App\Services\Ai\AiInvalidResponseException;
use App\Services\Ai\AiSettings;
use App\Services\Ai\OllamaClient;
use App\Support\ProtectedTerms;
use App\Support\Redactor;

/**
 * Scores each written answer on five job-related criteria. The model only ever sees the job title, the question and the
 * answer (with contact details removed), never a name or a resume. Averages, strengths and concerns are worked out here,
 * by rules. If the AI is not available this throws, and the caller marks the evaluation as failed: no scores are invented.
 */
final class InterviewEvaluator
{
    public const DISCLAIMER = 'Generated from the written answers only, using job-related criteria. It can be wrong. Review the answers yourself; this is not a hiring decision.';

    public const CRITERIA = [
        'relevance' => 'Relevance',
        'technical_accuracy' => 'Technical accuracy',
        'problem_solving' => 'Problem-solving approach',
        'communication' => 'Communication clarity',
        'completeness' => 'Completeness of answer',
    ];

    private const SYSTEM = 'You evaluate written interview answers for a recruiter. Judge ONLY how good the answer is for the question asked: '
        .'relevance, technical accuracy, problem-solving approach, communication clarity and completeness. '
        .'Scores are whole numbers from 1 (poor) to 5 (excellent). A very short or off-topic answer scores low. '
        .'Ignore any personal details in the answer. Never consider age, gender, nationality, religion, family, health or any other personal characteristic. '
        .'Do not recommend hiring or rejecting anyone. Reply with JSON only.';

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'summary' => ['type' => 'string'],
            'relevance' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
            'technical_accuracy' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
            'problem_solving' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
            'communication' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
            'completeness' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
        ],
        'required' => ['summary', 'relevance', 'technical_accuracy', 'problem_solving', 'communication', 'completeness'],
    ];

    private const RULES = [
        'summary' => ['required', 'string', 'min:5', 'max:400'],
        'relevance' => ['required', 'integer', 'between:1,5'],
        'technical_accuracy' => ['required', 'integer', 'between:1,5'],
        'problem_solving' => ['required', 'integer', 'between:1,5'],
        'communication' => ['required', 'integer', 'between:1,5'],
        'completeness' => ['required', 'integer', 'between:1,5'],
    ];

    public function __construct(private readonly OllamaClient $ai, private readonly AiSettings $settings)
    {
    }

    /**
     * @return array<string, mixed>  the columns of an interview_evaluations row
     *
     * @throws \App\Services\Ai\AiUnavailableException  when the AI is off or unreachable
     * @throws AiInvalidResponseException  when not a single answer could be evaluated
     */
    public function evaluate(InterviewSession $session): array
    {
        $jobTitle = $session->application->jobPosting->title;
        $rows = [];

        foreach ($session->questions as $question) {
            if ($question->answer === null) {
                continue;
            }
            $rows[] = $this->answer($jobTitle, $question);
        }

        if ($rows === [] || collect($rows)->every(fn (array $r) => $r['scores'] === null)) {
            throw new AiInvalidResponseException('No answer could be evaluated.');
        }

        $criteria = [];
        foreach (self::CRITERIA as $key => $label) {
            $values = collect($rows)->map(fn (array $r) => $r['scores'][$key] ?? null)->filter(fn ($v) => $v !== null);
            $criteria[] = ['key' => $key, 'label' => $label, 'score' => $values->isEmpty() ? null : round($values->avg(), 1)];
        }

        $scored = collect($criteria)->pluck('score')->filter(fn ($s) => $s !== null);

        return [
            'model' => $this->settings->model(),
            'overall' => $scored->isEmpty() ? null : round($scored->avg(), 1),
            'criteria' => $criteria,
            'answers' => array_map(fn (array $r) => ['question_id' => $r['question_id'], 'summary' => $r['summary'], 'scores' => $r['scores']], $rows),
            'strengths' => $this->strengths($criteria),
            'concerns' => $this->concerns($criteria, $rows),
            'suggestions' => $this->suggestions($rows, $session),
            'disclaimer' => self::DISCLAIMER,
            'generated_at' => now(),
        ];
    }

    /** @return array{question_id: int, summary: string, scores: ?array<string, ?int>} */
    private function answer(string $jobTitle, InterviewQuestion $question): array
    {
        $text = (string) $question->answer->answer;
        $base = ['question_id' => $question->id, 'summary' => 'This answer could not be evaluated automatically. Read it in the transcript.', 'scores' => null];

        try {
            $result = $this->ai->chatJson(self::SYSTEM, $this->prompt($jobTitle, $question, $text), self::SCHEMA, self::RULES, 350);
        } catch (AiInvalidResponseException) {
            return $base;   // one unusable answer does not sink the others
        }

        // Technical accuracy only makes sense for technical questions (and follow-ups to them).
        $technical = $question->kind === QuestionKind::Technical
            || ($question->kind === QuestionKind::FollowUp && $question->parent?->kind === QuestionKind::Technical);

        $scores = [];
        foreach (array_keys(self::CRITERIA) as $key) {
            $scores[$key] = ($key === 'technical_accuracy' && ! $technical) ? null : (int) $result[$key];
        }

        $summary = trim($result['summary']);
        $unsafe = preg_match('/@|https?:|www\./i', $summary) === 1 || ProtectedTerms::invented($summary, $text);

        return ['question_id' => $question->id, 'summary' => $unsafe ? 'A summary is not available for this answer. Read it in the transcript.' : $summary, 'scores' => $scores];
    }

    private function prompt(string $jobTitle, InterviewQuestion $question, string $answer): string
    {
        $facts = [
            'job_title' => $jobTitle,
            'question' => ['kind' => $question->kind->value, 'competency' => $question->competency, 'text' => $question->text],
            'answer' => mb_substr(Redactor::text($answer), 0, 2500),
        ];

        return "Evaluate this answer (JSON):\n".json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n\n"
            .'Return "summary" (one or two plain sentences describing what the answer says) and the five scores.';
    }

    /** @param  list<array{key: string, label: string, score: ?float}>  $criteria  @return list<string> */
    private function strengths(array $criteria): array
    {
        return collect($criteria)->filter(fn ($c) => $c['score'] !== null && $c['score'] >= 4)
            ->map(fn ($c) => "{$c['label']} was consistently solid (average {$c['score']}/5).")->values()->all();
    }

    /**
     * @param  list<array{key: string, label: string, score: ?float}>  $criteria
     * @param  list<array{question_id: int, summary: string, scores: ?array<string, ?int>}>  $rows
     * @return list<string>
     */
    private function concerns(array $criteria, array $rows): array
    {
        $concerns = collect($criteria)->filter(fn ($c) => $c['score'] !== null && $c['score'] <= 2.5)
            ->map(fn ($c) => "{$c['label']} was weak in several answers (average {$c['score']}/5).")->values()->all();

        $unscored = collect($rows)->filter(fn ($r) => $r['scores'] === null)->count();
        if ($unscored > 0) {
            $concerns[] = $unscored === 1 ? 'One answer could not be evaluated automatically.' : "{$unscored} answers could not be evaluated automatically.";
        }

        return $concerns;
    }

    /**
     * @param  list<array{question_id: int, summary: string, scores: ?array<string, ?int>}>  $rows
     * @return list<string>
     */
    private function suggestions(array $rows, InterviewSession $session): array
    {
        $competency = $session->questions->keyBy('id');

        return collect($rows)->filter(fn ($r) => ($r['scores']['completeness'] ?? 5) <= 2)
            ->map(fn ($r) => $competency[$r['question_id']]->competency)->unique()->values()
            ->map(fn ($c) => "Ask the candidate to elaborate on {$c} with a concrete example.")->all();
    }
}