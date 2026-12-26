<?php

namespace Database\Seeders;

use App\Enums\InterviewType;
use App\Models\ApplicantProfile;
use App\Models\Application;
use App\Models\InterviewSchedule;
use App\Models\JobCategory;
use App\Models\JobPosting;
use App\Models\RecruiterNote;
use App\Models\Resume;
use App\Models\ResumeExtraction;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

// Sample data for development and demos. Resume files do not exist on disk: the rows only carry demo paths.
class DemoDataSeeder extends Seeder
{
    // title, category, type, location, required skills, preferred skills, education, years, positions, status, deadline offset (days)
    private const JOBS = [
        ['Frontend Developer', 'Engineering', 'full_time', 'Manila', ['React', 'JavaScript', 'Tailwind CSS'], ['TypeScript', 'Testing'], 'bachelor', 2, 2, 'published', 30],
        ['Backend Developer (Laravel)', 'Engineering', 'full_time', 'Remote', ['PHP', 'Laravel', 'MySQL'], ['Redis', 'Docker'], 'bachelor', 3, 1, 'published', 25],
        ['UI/UX Designer', 'Design', 'full_time', 'Cebu', ['Figma', 'Wireframing', 'User research'], ['Prototyping'], 'associate', 2, 1, 'published', 20],
        ['Digital Marketing Specialist', 'Marketing', 'part_time', 'Remote', ['SEO', 'Content marketing', 'Analytics'], ['Google Ads'], 'bachelor', 1, 2, 'published', 15],
        ['Operations Coordinator', 'Operations', 'contract', 'Davao', ['Scheduling', 'Reporting', 'Communication'], ['Excel'], 'high_school', 1, 1, 'published', 12],
        ['HR Assistant', 'Human Resources', 'full_time', 'Manila', ['Recruitment', 'Documentation', 'Communication'], ['HRIS'], 'bachelor', 0, 1, 'published', 18],
        ['Data Analyst', 'Engineering', 'full_time', 'Remote', ['SQL', 'Excel', 'Data visualization'], ['Python', 'Power BI'], 'bachelor', 2, 1, 'published', 40],
        ['QA Engineer', 'Engineering', 'full_time', 'Pampanga', ['Test planning', 'Automation', 'Bug reporting'], ['Cypress', 'Selenium'], 'bachelor', 2, 2, 'published', 22],
        ['Graphic Design Intern', 'Design', 'internship', 'Manila', ['Photoshop', 'Illustrator'], ['Canva'], 'none', 0, 3, 'published', 10],
        ['IT Support Specialist', 'Engineering', 'temporary', 'Pampanga', ['Troubleshooting', 'Networking', 'Customer service'], ['Active Directory'], 'associate', 1, 1, 'published', 8],
        ['Mobile Developer', 'Engineering', 'full_time', 'Remote', ['React Native', 'JavaScript', 'REST APIs'], ['Firebase'], 'bachelor', 2, 1, 'draft', 35],
        ['Content Writer', 'Marketing', 'contract', 'Remote', ['Writing', 'Editing', 'Research'], ['SEO'], 'bachelor', 1, 1, 'published', -3],
    ];

    // name, job title, status, skills, degree, work period
    private const APPLICANTS = [
        ['Maria Santos', 'Frontend Developer', 'submitted', ['React', 'JavaScript', 'CSS', 'TypeScript', 'Testing'], "Bachelor's degree", '2023 - 2025'],
        ['Juan Dela Cruz', 'Frontend Developer', 'under_review', ['JavaScript', 'HTML', 'CSS', 'jQuery'], 'Associate degree', '2023 - 2024'],
        ['Angela Reyes', 'Frontend Developer', 'shortlisted', ['React', 'JavaScript', 'Tailwind CSS', 'Testing', 'Jest'], "Bachelor's degree", '2022 - 2025'],
        ['Mark Villanueva', 'Backend Developer (Laravel)', 'interview_scheduled', ['PHP', 'Laravel', 'MySQL', 'Git'], "Bachelor's degree", '2020 - 2025'],
        ['Sofia Garcia', 'Backend Developer (Laravel)', 'rejected', ['PHP', 'WordPress', 'MySQL'], 'Associate degree', '2024 - 2025'],
        ['Daniel Cruz', 'UI/UX Designer', 'withdrawn', ['Figma', 'Wireframing', 'Prototyping'], 'Associate degree', '2023 - 2025'],
        ['Patricia Lim', 'Digital Marketing Specialist', 'submitted', ['SEO', 'Content marketing', 'Google Ads', 'Copywriting'], "Bachelor's degree", '2024 - 2025'],
        ['Carlo Mendoza', 'Data Analyst', 'under_review', ['SQL', 'Excel', 'Python', 'Tableau'], "Bachelor's degree", '2023 - 2025'],
        ['Bianca Torres', 'QA Engineer', 'interview_completed', ['Test planning', 'Cypress', 'Bug reporting'], "Bachelor's degree", '2022 - 2025'],
        ['Paolo Ramos', 'HR Assistant', 'hired', ['Recruitment', 'Documentation', 'Communication', 'HRIS'], "Bachelor's degree", '2021 - 2024'],
    ];

    private const REMARKS = [
        'Angela Reyes' => 'Strong React portfolio.',
        'Sofia Garcia' => 'Missing required backend experience.',
        'Paolo Ramos' => 'Accepted the offer.',
    ];

    public function run(): void
    {
        if (JobPosting::query()->exists()) {
            return;
        }

        $recruiter = User::query()->where('email', 'recruiter@example.com')->firstOrFail();
        $categories = JobCategory::query()->pluck('id', 'name');

        $jobs = collect(self::JOBS)->mapWithKeys(fn (array $j) => [$j[0] => $this->job($recruiter, $categories->all(), $j)]);

        $applications = [];
        foreach (self::APPLICANTS as [$name, $jobTitle, $status, $skills, $degree, $period]) {
            $user = User::factory()->applicant()->create(['name' => $name, 'email' => Str::slug($name, '.').'@example.com']);
            $profile = ApplicantProfile::factory()->create(['user_id' => $user->id]);
            $resume = $this->resume($profile, $name, $skills, $degree, $period);

            $application = Application::factory()->create([
                'job_posting_id' => $jobs[$jobTitle]->id,
                'applicant_profile_id' => $profile->id,
                'resume_id' => $resume->id,
                'status' => $status,
                'cover_letter' => null,
                'extraction_snapshot' => $resume->extraction->structured,
            ]);

            if ($remark = self::REMARKS[$name] ?? null) {
                $application->statusHistories()->orderByDesc('id')->first()?->update(['remarks' => $remark]);
            }
            $applications[$name] = $application;
        }

        // The sample applicant has a verified resume but no applications yet, so applying can be tried.
        $alex = User::query()->where('email', 'applicant@example.com')->firstOrFail();
        $this->resume($alex->applicantProfile, 'Alex Applicant', ['JavaScript', 'React', 'SQL'], "Bachelor's degree", '2022 - 2024');

        RecruiterNote::factory()->create([
            'application_id' => $applications['Angela Reyes']->id,
            'author_id' => $recruiter->id,
            'body' => 'Portfolio is strong. Ask about testing experience in the interview.',
        ]);

        InterviewSchedule::factory()->create([
            'application_id' => $applications['Mark Villanueva']->id,
            'recruiter_id' => $recruiter->id,
            'starts_at' => now()->addDay()->setTime(10, 0),
            'ends_at' => now()->addDay()->setTime(11, 0),
            'type' => InterviewType::Video,
            'instructions' => 'Join through the meeting link sent to your email.',
        ]);

        InterviewSchedule::factory()->create([
            'application_id' => $applications['Bianca Torres']->id,
            'recruiter_id' => $recruiter->id,
            'starts_at' => now()->setTime(8, 0),
            'ends_at' => now()->setTime(9, 0),
            'type' => InterviewType::InPerson,
            'instructions' => 'Main office, 3rd floor reception. Bring a valid ID.',
        ]);
    }

    /** @param  array<string, int>  $categories */
    private function job(User $recruiter, array $categories, array $j): JobPosting
    {
        [$title, $category, $type, $location, $required, $preferred, $education, $years, $positions, $status, $offset] = $j;

        return JobPosting::factory()->withSkills($required, $preferred)->create([
            'recruiter_id' => $recruiter->id,
            'category_id' => $categories[$category],
            'title' => $title,
            'description' => "{$title} responsible for delivering high-quality work with the team. You will collaborate across departments, own your deliverables and help improve our processes.",
            'employment_type' => $type,
            'location' => $location,
            'education_level' => $education,
            'min_experience_years' => $years,
            'positions' => $positions,
            'status' => $status,
            'deadline' => now()->addDays($offset)->toDateString(),
            'published_at' => $status === 'published' ? now()->subDays(5) : null,
        ]);
    }

    /** @param  list<string>  $skills */
    private function resume(ApplicantProfile $profile, string $name, array $skills, string $degree, string $period): Resume
    {
        $slug = Str::slug($name);
        $resume = Resume::factory()->create([
            'applicant_profile_id' => $profile->id,
            'original_name' => "{$slug}-cv.pdf",
            'stored_path' => "resumes/demo/{$slug}.pdf",
        ]);

        ResumeExtraction::factory()->parsed()->verified()->create([
            'resume_id' => $resume->id,
            'structured' => [
                'full_name' => $name,
                'email' => Str::slug($name, '.').'@example.com',
                'phone' => '+63 917 000 0000',
                'location' => 'Manila',
                'summary' => 'Experienced professional with a background in the field and strong teamwork.',
                'skills' => $skills,
                'education' => [['institution' => 'Sample University', 'degree' => $degree, 'field' => '', 'year' => '2021']],
                'experience' => [['company' => 'Sample Company', 'title' => 'Experience', 'period' => $period, 'description' => '']],
                'certifications' => [],
                'keywords' => [],
            ],
        ]);

        return $resume->load('extraction');
    }
}