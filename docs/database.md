# Database design (B1)

MySQL 8, utf8mb4, timezone **Asia/Manila** (set `APP_TIMEZONE`). Interview times are stored as local wall-clock `DATETIME` values and serialised as `YYYY-MM-DDTHH:mm`, matching the API contract.

```mermaid
erDiagram
  users ||--o| applicant_profiles : has
  users ||--o| recruiter_profiles : has
  users ||--o{ job_postings : "recruiter creates"
  job_categories ||--o{ job_postings : groups
  job_postings ||--o{ job_skills : requires
  applicant_profiles ||--o{ applicant_skills : lists
  applicant_profiles ||--o{ resumes : uploads
  resumes ||--o| resume_extractions : "parsed into"
  job_postings ||--o{ applications : receives
  applicant_profiles ||--o{ applications : submits
  resumes ||--o{ applications : "used in"
  applications ||--o| candidate_match_scores : scored
  applications ||--o{ application_status_histories : tracks
  applications ||--o{ recruiter_notes : has
  applications ||--o{ interview_schedules : has
  applications ||--o| interview_sessions : "AI interview"
  interview_sessions ||--o{ interview_questions : contains
  interview_questions ||--o| interview_answers : answered
  interview_sessions ||--o| interview_evaluations : evaluated
  users ||--o{ notifications : receives
  users ||--o{ email_logs : "sent to"
  users ||--o{ audit_logs : performs
```

## Decisions worth knowing
- **Common profile fields** (`phone`, `location`) live on `users`. Role-specific fields live in `applicant_profiles` (headline) and `recruiter_profiles` (company, job title).
- **Notifications** use Laravel's own `notifications` table (database channel). The API shape `{ type, title, body, data }` is stored in its `data` JSON. `email_logs` tracks delivery and retries separately.
- **Statuses and types are MySQL enums** (and PHP backed enums in `app/Enums`). `ApplicationStatus` holds the allowed transitions, the withdraw rule and the typical path.
- **One application per applicant per job** (unique `job_posting_id` + `applicant_profile_id`). A withdrawn application still blocks re-applying.
- **Resumes** keep the private storage path hidden (`$hidden`). `resume_extractions` holds raw text, the structured JSON, confidence, and `verified_at`. An application stores an `extraction_snapshot` taken when the applicant applied, so later edits do not change what the recruiter evaluated.
- **Deleting protects history:** applications use `RESTRICT` on job, applicant profile and resume. Jobs, resumes, applications, users and categories use soft deletes. Child rows that have no meaning alone (skills, histories, notes, questions, answers) cascade.
- **Append-only audit log:** `AuditLog` rows cannot be updated or deleted through the model.
- **Mass-assignment safety:** `users.role`, `users.is_active`, `job_postings.recruiter_id/status/published_at` and `applications.status` are not fillable. Services set them explicitly.
- **Settings:** `system_settings` stores JSON values by key; secret settings are encrypted and never serialised (`SystemSetting::put($key, $value, $group, secret: true)`).
- **Interview conflicts** (no overlap per recruiter or per applicant) cannot be a MySQL constraint; the scheduling service checks inside a transaction with row locks (phase B6).

## Sample data (development and testing only)
`php artisan migrate:fresh --seed` creates `admin@example.com`, `recruiter@example.com` and `applicant@example.com` (password `password`), 5 categories, default settings, 12 jobs, 10 applicants at different stages with history, a note and 2 interviews. **Nothing sample is created in production.** The first administrator is created from `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD` (12+ characters).