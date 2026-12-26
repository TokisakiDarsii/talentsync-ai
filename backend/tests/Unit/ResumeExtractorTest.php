<?php

namespace Tests\Unit;

use App\Services\Resumes\ResumeExtractor;
use App\Support\SkillVocabulary;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\MakesResumeFiles;

class ResumeExtractorTest extends TestCase
{
    use MakesResumeFiles;

    /** @return array{structured: array<string, mixed>, confidence: float} */
    private function extract(array $lines): array
    {
        return (new ResumeExtractor())->extract(implode("\n", $lines));
    }

    public function test_a_conventional_resume_is_read_into_its_parts(): void
    {
        $result = $this->extract($this->sampleResumeLines());
        $r = $result['structured'];

        $this->assertSame('Maria Santos', $r['full_name']);
        $this->assertSame('maria.santos@example.com', $r['email']);
        $this->assertSame('+63 917 123 4567', $r['phone']);
        $this->assertSame('Manila, Philippines', $r['location']);
        $this->assertStringContainsString('Frontend developer', $r['summary']);
        $this->assertSame(['React', 'JavaScript', 'Tailwind CSS', 'SQL'], $r['skills']);
        $this->assertContains('HTML', $r['keywords']);
        $this->assertSame(['AWS Cloud Practitioner'], $r['certifications']);
        $this->assertGreaterThanOrEqual(0.9, $result['confidence']);
    }

    public function test_work_experience_is_split_into_jobs_with_periods(): void
    {
        $jobs = $this->extract($this->sampleResumeLines())['structured']['experience'];

        $this->assertCount(2, $jobs);
        $this->assertSame('Frontend Developer', $jobs[0]['title']);
        $this->assertSame('Sample Company', $jobs[0]['company']);
        $this->assertSame('2022 - Present', $jobs[0]['period']);
        $this->assertSame('Built React and JavaScript interfaces for internal tools', $jobs[0]['description']);
        $this->assertSame('Junior Developer', $jobs[1]['title']);
        $this->assertSame('Acme Corp', $jobs[1]['company']);
        $this->assertSame('2020 - 2021', $jobs[1]['period']);
    }

    public function test_education_is_split_into_institution_degree_field_and_year(): void
    {
        $education = $this->extract($this->sampleResumeLines())['structured']['education'];

        $this->assertSame([[
            'institution' => 'Polytechnic University of the Philippines',
            'degree' => 'Bachelor of Science',
            'field' => 'Computer Engineering',
            'year' => '2020',
        ]], $education);
    }

    public function test_the_company_can_come_before_the_title(): void
    {
        $jobs = $this->extract(['Experience', 'Acme Corp | Web Developer | 2019 - 2021', '- Built sites'])['structured']['experience'];

        $this->assertSame('Web Developer', $jobs[0]['title']);
        $this->assertSame('Acme Corp', $jobs[0]['company']);
    }

    public function test_month_and_year_ranges_are_reduced_to_years(): void
    {
        $jobs = $this->extract(['Experience', 'QA Analyst, Beta Inc', 'March 2019 - Dec 2021'])['structured']['experience'];

        $this->assertSame('2019 - 2021', $jobs[0]['period']);
    }

    public function test_skills_with_category_labels_are_cleaned(): void
    {
        $r = $this->extract(['Skills', 'Languages: PHP, JavaScript', 'Tools: Git; Docker | Figma'])['structured'];

        $this->assertSame(['PHP', 'JavaScript', 'Git', 'Docker', 'Figma'], $r['skills']);
    }

    public function test_without_a_skills_section_known_technologies_are_still_found(): void
    {
        $r = $this->extract(['I build websites with Laravel, MySQL and React for small businesses.'])['structured'];

        $this->assertEqualsCanonicalizing(['Laravel', 'MySQL', 'React'], $r['skills']);
        $this->assertSame([], $r['keywords']);
    }

    public function test_things_that_are_not_there_stay_empty(): void
    {
        $result = $this->extract(['Just a short note without any details.']);

        $this->assertSame('', $result['structured']['email']);
        $this->assertSame('', $result['structured']['phone']);
        $this->assertSame([], $result['structured']['experience']);
        $this->assertSame([], $result['structured']['education']);
        $this->assertLessThan(0.3, $result['confidence']);
    }

    public function test_a_job_title_is_not_mistaken_for_the_name(): void
    {
        $r = $this->extract(['Software Engineer', 'Juan Dela Cruz', 'juan@example.com'])['structured'];

        $this->assertSame('Juan Dela Cruz', $r['full_name']);
    }

    public function test_phone_numbers_are_not_confused_with_year_ranges(): void
    {
        $r = $this->extract(['Pat Reyes', 'Experience 2018 - 2021', '0917 555 1234'])['structured'];

        $this->assertSame('0917 555 1234', $r['phone']);
    }

    public function test_the_skill_list_matches_whole_words_only(): void
    {
        $hits = SkillVocabulary::hits('I use JavaScript, MySQL and c++ every day. Not Javascripty.');

        $this->assertContains('JavaScript', $hits);
        $this->assertContains('MySQL', $hits);
        $this->assertContains('C++', $hits);
        $this->assertNotContains('Java', $hits, 'Java must not match inside JavaScript');
        $this->assertNotContains('SQL', $hits, 'SQL must not match inside MySQL');
    }
}