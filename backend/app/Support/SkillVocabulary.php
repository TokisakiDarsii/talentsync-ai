<?php

namespace App\Support;

/** Common skills and tools used to spot technologies mentioned anywhere in a resume. */
final class SkillVocabulary
{
    /** @return list<string> */
    public static function all(): array
    {
        return [
            'JavaScript', 'TypeScript', 'React', 'React Native', 'Redux', 'Vue', 'Nuxt', 'Angular', 'Svelte', 'Next.js', 'Node.js', 'Express',
            'HTML', 'CSS', 'Sass', 'Tailwind CSS', 'Bootstrap', 'jQuery', 'PHP', 'Laravel', 'Symfony', 'CodeIgniter', 'WordPress',
            'Python', 'Django', 'Flask', 'FastAPI', 'Java', 'Spring Boot', 'Kotlin', 'Swift', 'Flutter', 'Dart', 'C#', '.NET', 'ASP.NET',
            'C++', 'Ruby', 'Ruby on Rails', 'Golang', 'Rust', 'Bash', 'PowerShell',
            'SQL', 'MySQL', 'PostgreSQL', 'MongoDB', 'Redis', 'SQLite', 'Oracle', 'Firebase', 'GraphQL', 'REST APIs', 'Elasticsearch',
            'Pandas', 'NumPy', 'Machine learning', 'Data analysis', 'Data visualization', 'ETL', 'Power BI', 'Tableau', 'Excel', 'Google Sheets', 'Looker',
            'Docker', 'Kubernetes', 'Git', 'GitHub', 'GitLab', 'Linux', 'AWS', 'Azure', 'Google Cloud', 'CI/CD', 'Jenkins', 'Terraform', 'Nginx', 'Apache',
            'Test planning', 'Test automation', 'Automation testing', 'Manual testing', 'Bug reporting', 'Cypress', 'Selenium', 'Jest', 'PHPUnit',
            'Playwright', 'Postman', 'Unit testing', 'Regression testing',
            'Figma', 'Adobe XD', 'Sketch', 'Photoshop', 'Illustrator', 'InDesign', 'Canva', 'Wireframing', 'Prototyping', 'User research', 'UX design', 'UI design',
            'SEO', 'SEM', 'Google Ads', 'Google Analytics', 'Content marketing', 'Social media marketing', 'Email marketing', 'Copywriting', 'Facebook Ads', 'HubSpot', 'Mailchimp',
            'HRIS', 'Recruitment', 'Payroll', 'Onboarding', 'Active Directory', 'Troubleshooting', 'Networking', 'Help desk', 'Customer service',
            'Inventory management', 'Microsoft Office', 'SAP', 'QuickBooks', 'Salesforce', 'Jira', 'Trello', 'Agile', 'Scrum', 'Project management',
        ];
    }

    /**
     * The terms from the list that appear in the text, as whole words, in list order.
     *
     * @return list<string>
     */
    public static function hits(string $text): array
    {
        $found = [];

        foreach (self::all() as $term) {
            $pattern = '/(?<![\p{L}\p{N}+#.])'.preg_quote($term, '/').'(?![\p{L}\p{N}+#])/iu';
            if (preg_match($pattern, $text) === 1) {
                $found[] = $term;
            }
        }

        return $found;
    }
}