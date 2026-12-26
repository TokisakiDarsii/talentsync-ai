<?php

namespace App\Services\Matching;

use App\Enums\SkillType;
use App\Enums\TaskStatus;
use App\Models\Application;
use App\Models\CandidateMatchScore;
use Throwable;

final class MatchService
{
    public function __construct(
        private readonly CandidateMatcher $matcher,
        private readonly MatchNarrator $narrator,
    ) {
    }

    /** Scores one application and saves the result. A failure is saved on the row, never thrown. */
    public function run(int $applicationId): void
    {
        $application = Application::query()->with(['jobPosting.skills'])->find($applicationId);
        if ($application === null) {
            return;
        }

        $row = CandidateMatchScore::query()->where('application_id', $application->id)->first()
            ?? (new CandidateMatchScore())->forceFill(['application_id' => $application->id]);
        $row->forceFill(['status' => TaskStatus::Processing, 'error' => null])->save();

        try {
            $snapshot = is_array($application->extraction_snapshot) ? $application->extraction_snapshot : null;
            if ($snapshot === null) {
                $this->fail($row, 'The resume details are missing, so there is nothing to analyse.');

                return;
            }

            $job = $this->jobFacts($application);
            $weights = MatchSettings::weights();
            $result = $this->matcher->score($job, $snapshot, $weights, MatchSettings::thresholds());
            $text = $this->narrator->narrate($result, $job, $snapshot);

            $points = $result['review_points'];
            if ($text['note'] !== null) {
                $points[] = $text['note'];
            }

            $row->forceFill([
                'status' => TaskStatus::Completed,
                'overall' => $result['overall'],
                'level' => $result['level'],
                'criteria' => $result['criteria'],
                'matching_skills' => $result['matching_skills'],
                'missing_skills' => $result['missing_skills'],
                'preferred_matching' => $result['preferred_matching'],
                'preferred_missing' => $result['preferred_missing'],
                'analysis' => ['summary' => $text['summary'], 'strengths' => $result['strengths'], 'review_points' => $points],
                'explanation' => $text['explanation'],
                'weights' => $weights,
                'model' => $text['model'],
                'error' => null,
                'generated_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            report($e);
            $this->fail($row, 'The analysis could not be completed.');
        }
    }

    public function fail(CandidateMatchScore $row, string $message): void
    {
        $row->forceFill(['status' => TaskStatus::Failed, 'error' => $message])->save();
    }

    /** @return array<string, mixed> */
    private function jobFacts(Application $application): array
    {
        $job = $application->jobPosting;
        $names = fn (SkillType $type) => $job->skills->filter(fn ($s) => $s->type === $type)->pluck('name')->values()->all();

        return [
            'title' => $job->title,
            'required' => $names(SkillType::Required),
            'preferred' => $names(SkillType::Preferred),
            'min_years' => (int) $job->min_experience_years,
            'education' => $job->education_level,
        ];
    }
}