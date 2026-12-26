<?php

namespace App\Services\Interviews;

use App\Enums\QuestionKind;
use App\Enums\SkillType;
use App\Models\JobPosting;
use App\Services\Ai\AiInvalidResponseException;
use App\Services\Ai\AiSettings;
use App\Services\Ai\AiUnavailableException;
use App\Services\Ai\OllamaClient;
use App\Support\ProtectedTerms;

/**
 * Writes interview questions from the job description only. The applicant is never part of the input.
 * Anything the AI writes is checked, and job-based template questions fill any gap, so this always delivers.
 */
final class InterviewQuestionGenerator
{
    public const MODEL = 'rules-v1';

    private const BEHAVIORAL = [
        ['Teamwork', 'Describe a time you worked with a team to deliver something. What was your role and what was the outcome?'],
        ['Time management', 'Tell us about a time you had to meet a tight deadline. How did you prioritise your work?'],
        ['Problem solving', 'Describe a difficult problem you solved at work or in school. What steps did you take?'],
        ['Communication', 'Give an example of explaining something complex to someone unfamiliar with it. How did you approach it?'],
        ['Adaptability', 'Tell us about a time you had to learn something new quickly for a task. How did you go about it?'],
        ['Handling feedback', 'Describe feedback that was hard to hear. What did you change afterwards?'],
    ];

    private const SYSTEM = 'You write interview questions for a recruiter, based only on the job description the user sends. '
        .'Every question must be about the work itself: skills, experience, problem solving and working with others. '
        .'Each question must be answerable in writing in a few sentences. '
        .'Never ask about age, gender, marital or family status, children, religion, race, nationality, origin, health, disability, pregnancy, politics or any other personal characteristic. '
        .'Reply with JSON only.';

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'questions' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => ['technical', 'behavioral']],
                        'competency' => ['type' => 'string'],
                        'text' => ['type' => 'string'],
                    ],
                    'required' => ['kind', 'competency', 'text'],
                ],
            ],
        ],
        'required' => ['questions'],
    ];

    private const RULES = [
        'questions' => ['required', 'array', 'min:1', 'max:16'],
        'questions.*.kind' => ['required', 'in:technical,behavioral'],
        'questions.*.competency' => ['required', 'string', 'min:2', 'max:100'],
        'questions.*.text' => ['required', 'string', 'min:20', 'max:300'],
    ];

    public function __construct(private readonly OllamaClient $ai, private readonly AiSettings $settings)
    {
    }

    /** @return array{questions: list<array{kind: string, competency: string, text: string}>, model: string} */
    public function generate(JobPosting $job, int $technical, int $behavioral): array
    {
        $required = $job->skillNames(SkillType::Required);
        $preferred = $job->skillNames(SkillType::Preferred);
        $wanted = ['technical' => $technical, 'behavioral' => $behavioral];

        $fromAi = ['technical' => [], 'behavioral' => []];
        try {
            $answer = $this->ai->chatJson(self::SYSTEM, $this->prompt($job, $required, $preferred, $wanted), self::SCHEMA, self::RULES, 900);

            foreach ($answer['questions'] as $question) {
                $kind = $question['kind'];
                $text = trim($question['text']);
                $competency = trim($question['competency']);

                if (count($fromAi[$kind]) >= $wanted[$kind] || ! $this->acceptable($text, $competency, $fromAi)) {
                    continue;
                }
                $fromAi[$kind][] = ['kind' => $kind, 'competency' => $competency, 'text' => $text];
            }
        } catch (AiUnavailableException|AiInvalidResponseException) {
            // The templates below take over.
        }

        $questions = [];
        foreach (['technical', 'behavioral'] as $kind) {
            $made = $fromAi[$kind];
            for ($i = count($made); $i < $wanted[$kind]; $i++) {
                $made[] = $kind === 'technical' ? $this->technicalTemplate($required, $job->title, $i) : $this->behavioralTemplate($i);
            }
            array_push($questions, ...$made);
        }

        $usedAi = $fromAi['technical'] !== [] || $fromAi['behavioral'] !== [];

        return ['questions' => $questions, 'model' => $usedAi ? $this->settings->model() : self::MODEL];
    }

    /**
     * @param  array<string, list<array<string, string>>>  $taken
     */
    private function acceptable(string $text, string $competency, array $taken): bool
    {
        if (ProtectedTerms::inQuestion($text.' '.$competency) || preg_match('/@|https?:|www\./i', $text) === 1) {
            return false;
        }

        foreach ($taken as $list) {
            foreach ($list as $existing) {
                if (mb_strtolower($existing['text']) === mb_strtolower($text)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $required
     * @param  list<string>  $preferred
     * @param  array<string, int>  $wanted
     */
    private function prompt(JobPosting $job, array $required, array $preferred, array $wanted): string
    {
        $facts = [
            'job_title' => $job->title,
            'description' => mb_substr((string) $job->description, 0, 1500),
            'required_skills' => $required,
            'preferred_skills' => $preferred,
        ];

        return "Job (JSON):\n".json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n\n"
            ."Write exactly {$wanted['technical']} technical questions (kind \"technical\", each about a skill or task of this job) "
            ."and exactly {$wanted['behavioral']} behavioral questions (kind \"behavioral\", about how the person works). "
            .'Give each a short competency name.';
    }

    /** @param  list<string>  $skills */
    private function technicalTemplate(array $skills, string $jobTitle, int $index): array
    {
        $skill = $skills !== [] ? $skills[$index % count($skills)] : $jobTitle;
        $round = $skills !== [] ? intdiv($index, count($skills)) : $index;

        return [
            'kind' => QuestionKind::Technical->value,
            'competency' => $skill,
            'text' => $round === 0
                ? "Explain how you have used {$skill} in a project or task, and describe one challenge you faced."
                : "What practices do you follow when working with {$skill}, and why do you follow them?",
        ];
    }

    private function behavioralTemplate(int $index): array
    {
        [$competency, $text] = self::BEHAVIORAL[$index % count(self::BEHAVIORAL)];

        return ['kind' => QuestionKind::Behavioral->value, 'competency' => $competency, 'text' => $text];
    }
}