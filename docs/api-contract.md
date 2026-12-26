# API Contract (v0)

Base URL: `/api`. Auth: Sanctum SPA cookies. First call `GET /sanctum/csrf-cookie`.

## Conventions
- Success: `{ "data": ... }` (Laravel API Resources). Lists add `links` and `meta` (pagination: `?page=&per_page=`).
- Error: `{ "message": "...", "errors": { "field": ["..."] } }` (`errors` only for 422).
- Status codes: 200/201 ok, 204 no body, 401 unauthenticated, 403 forbidden, 404, 409 conflict (duplicate application, schedule conflict), 419 CSRF expired, 422 validation, 429 rate limited, 503 AI unavailable.
- Roles: `admin`, `recruiter`, `applicant`. User shape: `{ id, name, email, role, email_verified_at, is_active }`.
- AI tasks are async: response includes `status: pending|processing|completed|failed`; client polls or receives a Reverb event.

## Endpoints
| Module | Method + path | Roles |
|---|---|---|
| Auth | POST /register, /login, /logout, /forgot-password, /reset-password; GET /user; POST /email/verification-notification | public / any |
| Profile | GET/PUT /profile | any |
| Users | GET/POST/PUT /users, PATCH /users/{id}/active | admin |
| Categories | GET/POST/PUT/DELETE /job-categories | admin (GET any) |
| Jobs | GET /jobs, GET /jobs/{id} | any |
| Jobs | POST /jobs, PUT/DELETE /jobs/{id}, PATCH /jobs/{id}/publish | recruiter |
| Applications | POST /applications | applicant |
| Applications | GET /applications, GET /applications/{id} | scoped by role |
| Applications | PATCH /applications/{id}/status | recruiter |
| Applications | POST /applications/{id}/withdraw | applicant |
| Notes | GET/POST /applications/{id}/notes | recruiter |
| Resumes | POST /resumes/upload, GET /resumes/{id}, POST /resumes/{id}/parse, PUT /resumes/{id}/extraction | applicant (owner), recruiter (read) |
| AI | POST /ai/resume-analysis, POST /ai/candidate-matching | recruiter |
| AI | POST /ai/interview/generate | recruiter |
| AI | POST /ai/interview/evaluate | recruiter |
| Interviews (AI session) | POST /interview-sessions/{id}/start, POST /interview-sessions/{id}/answers, POST /interview-sessions/{id}/submit | applicant (one-shot) |
| Schedules | GET/POST/PUT/DELETE /interviews | recruiter (GET also applicant, own) |
| Notifications | GET /notifications, PATCH /notifications/{id}/read, POST /notifications/read-all | any |
| Reports | GET /reports/{type}, GET /reports/{type}/export | admin, recruiter |
| Dashboard | GET /dashboard | admin, recruiter, applicant |

Detailed request/response shapes are added per module as each phase starts.
## Jobs (F2)
Job object: `{ id, title, category_id, category: {id,name}, description, required_skills: [], preferred_skills: [], education_level (none|high_school|associate|bachelor|master|doctorate), min_experience_years, employment_type (full_time|part_time|contract|internship|temporary), location, deadline (YYYY-MM-DD), positions, status (draft|published), applications_count, has_applied, created_at }`

- `GET /job-categories` -> `{ data: [{id, name}] }`
- `GET /jobs?search=&category_id=&employment_type=&location=&status=&page=&per_page=` -> `{ data: [Job], meta: { current_page, last_page, total } }`. Applicants only see published jobs whose deadline has not passed; recruiters see their own jobs (all statuses); `status` filter is ignored for applicants.
- `GET /jobs/{id}` -> `{ data: Job }`, 404 if not visible to the caller.
- `POST /jobs` (recruiter) -> 201 `{ data: Job }`, created as `draft`; 422 on validation errors.
- `PUT /jobs/{id}` (owner recruiter) -> `{ data: Job }`.
- `PATCH /jobs/{id}/publish` body `{ published: bool }` -> `{ data: Job }`; 422 if publishing with a past deadline.
- `DELETE /jobs/{id}` (owner recruiter) -> 204 (soft delete).
- `POST /applications` body `{ job_id, cover_letter? }` (applicant) -> 201 `{ data: { id, job_id, status: "submitted" } }`; 409 if already applied; 422 if the job is closed or unpublished. Resume selection is added in F3.

## Resumes (F3a)
Resume object: `{ id, original_name, mime, size, created_at, parse_status (pending|processing|parsed|failed), error, verified_at, extraction }`.
`extraction` is null unless `parse_status` is `parsed`: `{ full_name, email, phone, location, summary, skills: [], education: [{institution, degree, field, year}], experience: [{company, title, period, description}], certifications: [], keywords: [], confidence (0-1) }`.
Applicants only ever see their own resumes. Parsing is asynchronous (queue job); clients poll `GET /resumes/{id}` while status is pending or processing.

- `GET /resumes` -> `{ data: [Resume] }`
- `POST /resumes/upload` multipart field `file` (PDF or DOCX, max 5 MB) -> 201 `{ data: Resume }`; 422 `{ errors: { file: [...] } }`
- `GET /resumes/{id}` -> `{ data: Resume }`
- `POST /resumes/{id}/parse` re-runs extraction -> `{ data: Resume }`
- `PUT /resumes/{id}/extraction` body = extraction fields; sets `verified_at` -> `{ data: Resume }`; 409 if not parsed; 422 on invalid email
- `DELETE /resumes/{id}` -> 204; 409 if attached to an application

Change to `POST /applications` (F3a): body is now `{ job_id, resume_id, cover_letter? }`. `resume_id` must be one of the caller's resumes with `parse_status = parsed`, else 422 `{ errors: { resume_id: [...] } }`.

## Applications (F3b)
Application object: `{ id, job_id, job: {id, title, location, employment_type}, status, cover_letter, resume: {id, original_name}, created_at, updated_at, can_withdraw, allowed_next_statuses: [], applicant: {name, email} (recruiter only) }`.
Detail adds `history: [{ id, from_status, to_status, changed_by: {name, role}, remarks, created_at }]` and, for recruiters only, `notes: [{ id, body, author: {name}, created_at }]` and `extraction` (the applicant's resume details snapshot plus `verified`).
Statuses: submitted, under_review, shortlisted, interview_scheduled, interview_completed, for_final_evaluation, offered, hired, rejected, withdrawn.
Server-defined recruiter transitions: submitted -> under_review; under_review -> shortlisted; shortlisted -> interview_scheduled; interview_scheduled -> interview_completed; interview_completed -> for_final_evaluation; for_final_evaluation -> offered; offered -> hired; rejected is allowed from every non-terminal status. hired, rejected and withdrawn are terminal. Applicants may withdraw while submitted, under_review, shortlisted or interview_scheduled. A withdrawn application still blocks re-applying (unique job + applicant).
Applicants only see their own applications (others are 404); recruiters see applications for their jobs; admins get 403 until the admin phase.

- `GET /applications?status=&job_id=&search=&page=&per_page=` -> `{ data: [Application], meta }`
- `GET /applications/{id}` -> `{ data: Application (detail) }`
- `POST /applications` -> 201 `{ data: Application }` (see F3a for the body)
- `PATCH /applications/{id}/status` body `{ status, remarks? (max 500) }` (recruiter) -> `{ data: Application (detail) }`; 422 `{ errors: { status: [...] } }` if the change is not allowed. Every change appends a history row with previous status, new status, changed_by, remarks and timestamp.
- `POST /applications/{id}/withdraw` (applicant) -> `{ data: Application (detail) }`; 409 if no longer withdrawable
- `GET /applications/{id}/notes` and `POST /applications/{id}/notes` body `{ body (max 1000) }` (recruiter only) -> 201 `{ data: Note }`

## Interviews (F4a)
Interview object: `{ id, application_id, job: {id, title}, start, end, type (video|phone|in_person), instructions, status (scheduled|cancelled), cancel_reason, created_at }`. Recruiters also get `applicant: {name, email}` and `attendance (pending|attended|no_show)`; applicants never receive attendance.
`start` and `end` are local wall-clock strings `YYYY-MM-DDTHH:mm` in the application timezone (no offset).
Rules: start must be in the future; end after start on the same day; maximum 8 hours; no overlap for the recruiter and no overlap for the applicant (across all of their applications), otherwise 409 with a readable message; only applications in `shortlisted` or `interview_scheduled` can be scheduled (422 `application_id`). Creating an interview for a `shortlisted` application moves it to `interview_scheduled` and appends a status-history row (changed by the recruiter, with remarks). Cancelling does not change the application status. Attendance can only be recorded on or after the interview day. Only `scheduled` interviews can be rescheduled, cancelled or marked.

- `GET /interviews?from=YYYY-MM-DD&to=YYYY-MM-DD` -> `{ data: [Interview] }` (by start date, inclusive). Recruiters see all of theirs; applicants only their own.
- `GET /interviews?upcoming=1&limit=5` -> next scheduled interviews that have not ended.
- `POST /interviews` body `{ application_id, start, end, type, instructions? (max 1000) }` (recruiter) -> 201 `{ data: Interview }`
- `PUT /interviews/{id}` body `{ start, end, type, instructions? }` (recruiter) -> `{ data: Interview }` (reschedule; resets attendance)
- `PATCH /interviews/{id}/cancel` body `{ reason? (max 300) }` (recruiter) -> `{ data: Interview }`
- `PATCH /interviews/{id}/attendance` body `{ attendance }` (recruiter) -> `{ data: Interview }`
Notifications for invitations, reminders, reschedules and cancellations are added with the notification and mail phases.

## AI interview sessions (F4b)
One session per application (a discarded session can be generated again). Session statuses: generating, generation_failed, ready, in_progress, submitted, abandoned. Question kinds: technical, behavioral, follow_up. Generation and evaluation are asynchronous (queue jobs); clients poll `GET /interview-sessions/{id}` while `status = generating` or `evaluation_status` is `pending|processing`. `evaluation_status`: none, pending, processing, completed, failed.

Recruiter session: `{ id, application_id, applicant: {name}, job: {title}, status, created_at, started_at, submitted_at, question_count, questions: [{id, kind, competency, text, parent_id}], answers: [{question_id, answer, answered_at}], evaluation_status, evaluation, reviewed_at, reviewed_by, recruiter_comment }`.
`evaluation` (recruiter only, null until completed): `{ generated_at, model, criteria: [{key, label, score 1-5 or null}], overall, answers: [{question_id, summary, scores: {relevance, technical_accuracy, problem_solving, communication, completeness}}], strengths: [], concerns: [], suggestions: [], disclaimer }`. `technical_accuracy` is null for behavioral questions. Scores are decision support only; nothing in this module changes an application status or hires or rejects anyone. Evaluation uses job-related criteria only and never names, photos or demographics.
Applicant session (never includes questions not yet asked, answers of others, or any evaluation): `{ id, application_id, job: {title}, status, question_count, answered_count }`. Applicants cannot see sessions that are `generating` or `generation_failed` (404).

One-shot rules: `start` is allowed once (`ready` only); a started interview cannot be resumed. `abandon` is idempotent and marks an in-progress session as `abandoned` (the page calls it when the applicant leaves or reopens a started interview). The backend scheduler also marks in-progress sessions `abandoned` after a timeout (planned: 2 hours). Follow-up questions may be appended by the server after short answers (at most 2 per session).

- `GET /interview-sessions?application_id=` -> `{ data: [Session] }`
- `GET /interview-sessions/{id}` -> `{ data: Session }`
- `POST /ai/interview/generate` body `{ application_id, technical_count (0-6), behavioral_count (0-6) }` (recruiter; total 1-8) -> 202 `{ data: Session }` with `status: generating`; 409 if a session already exists; 422 if the application is closed or counts are invalid.
- `POST /ai/interview/evaluate` body `{ session_id }` (recruiter) -> 202; re-runs a failed evaluation; 409 if not submitted, already running or already completed.
- `DELETE /interview-sessions/{id}` (recruiter) -> 204 only while `ready` or `generation_failed`; 409 otherwise.
- `PUT /interview-sessions/{id}/review` body `{ comment? (max 1000) }` (recruiter) -> `{ data: Session }`; sets `reviewed_at` and `reviewed_by`; only for `submitted` or `abandoned`.
- `POST /interview-sessions/{id}/start` (applicant) -> `{ data: ApplicantSession, question }`
- `POST /interview-sessions/{id}/answers` body `{ question_id, answer (1-2000 chars) }` (applicant) -> `{ data: { done, question, answered_count } }`; 409 if it is not the current question.
- `POST /interview-sessions/{id}/submit` (applicant) -> `{ data: ApplicantSession }`; 409 if questions remain. Queues the evaluation.
- `POST /interview-sessions/{id}/abandon` (applicant) -> `{ data: ApplicantSession }`

## Notifications (F4c)
Notification object: `{ id, type, title, body, data, read_at (null when unread), created_at }`. `data` holds ids only (for example `application_id`, `interview_id`, `session_id`); the frontend decides which page each type opens. Users only ever see their own notifications.
Types: `application_submitted`, `application_withdrawn`, `application_status_changed` (data also has `status`), `interview_scheduled`, `interview_rescheduled`, `interview_cancelled`, `ai_interview_invited`, `ai_interview_submitted`, `ai_interview_abandoned`. Interview reminders (scheduler) are added in the backend phase.
Recipients: recruiter gets submitted, withdrawn, ai_interview_submitted, ai_interview_abandoned; applicant gets status_changed, interview_*, ai_interview_invited. Notifications are created by the action that causes them. In the backend they are Laravel database notifications, delivered live over Laravel Reverb (the SPA polls every 15 s until then).

- `GET /notifications?unread=1&page=&per_page=` -> `{ data: [Notification], meta: { current_page, last_page, total, unread_count } }` (newest first; `unread_count` always counts every unread notification, not just the filtered page)
- `PATCH /notifications/{id}/read` -> `{ data: Notification }`; 404 for another user's notification
- `POST /notifications/read-all` -> `{ data: { updated } }`

## Dashboard (F5)
`GET /dashboard` -> `{ data: { role, stats, charts?, upcoming_interviews } }`, scoped to the caller (admin: everything; recruiter: own jobs and their applications; applicant: own applications). `upcoming_interviews` holds the next 5 scheduled interviews that have not ended: `{ id, start, end, type, job: {id, title}, applicant?: {name} }` (`applicant` only for staff). `charts` (admin and recruiter only): `status_distribution: [{ status, label, count, share }]` (non-zero only) and `monthly: [{ month, applications, interviews, hires }]` for the last 6 months.
Stats by role:
- admin: `total_users, recruiters, applicants, job_postings, active_vacancies, applications, hired`
- recruiter: `active_jobs, applications, under_review, shortlisted, upcoming_interviews, hired`
- applicant: `applications, active_applications, upcoming_interviews, offers`
"Active vacancy" = published and deadline not passed. under_review and shortlisted count applications whose current status is that status. "Active application" = not hired, rejected or withdrawn. "Offers" = current status offered or hired.

## Reports (F5)
Admin and recruiter only (applicants get 403). Recruiters only see data for their own jobs; admins see everything. Types: `applications-per-job`, `status-distribution`, `monthly-activity`, `conversion`, `interviews`, `hiring`.
- `GET /reports/{type}` -> `{ data: { type, columns: [{ key, label, type: text|number|percent|days }], rows: [ {...} ] } }`; 404 for an unknown type. `monthly-activity` accepts `months=3|6|12` (default 6). Percentages are numbers with one decimal (42.9 means 42.9%) and `null` when the denominator is zero.
- `GET /reports/{type}/export` -> `text/csv; charset=utf-8` with `Content-Disposition: attachment`, built from the same `columns` and `rows`.

Definitions: an application "reached" a stage if its status history contains that stage. Conversion lists the 8 forward stages (submitted ... hired) with `count`, `from_previous` and `from_start`. Interview outcomes are checked in this order: cancelled, attended, no-show, upcoming (not ended), awaiting attendance record (ended without a record). Hiring: `fill_rate` = hired / open positions; `avg_days_to_hire` = average days from application to the hired status, null when nobody was hired.

CSV export rules (the backend must implement all of them): UTF-8 with a byte-order mark; header row from the column labels; fields containing commas, quotes or line breaks are quoted with quotes doubled; text cells that begin with `=`, `+`, `-`, `@`, a tab or a carriage return are prefixed with a single quote to prevent spreadsheet formula injection (numbers are not touched). Reference implementation: `src/mocks/csv.js`.

## Candidate matching and ranking (F7)
Recruiter only (applicants and admins get 403). Applications and jobs that are not the recruiter's own return 404. Matching is asynchronous (queue job): clients poll while `status` is `pending` or `processing`.
Match object: `{ application_id, status (pending|processing|completed|failed), error, overall (0-100 or null), level (strong|partial|weak|null), criteria: [{ key, label, weight, score (0-100 or null), detail }], matching_skills: [], missing_skills: [], preferred_matching: [], preferred_missing: [], experience_years, analysis: { summary, strengths: [], review_points: [] }, explanation, weights, thresholds: { strong: 75, partial: 50 }, disclaimer, model, generated_at, override: { level, reason, by, at } | null }`.
Scoring rules (deterministic; the language model only writes `explanation` and `analysis.summary`, it never decides the score):
- Criteria and default weights: required_skills 45, preferred_skills 15, experience 25, education 15. Weights are stored in `system_settings` and editable by the admin.
- A criterion that does not apply (no preferred skills, minimum experience 0, education requirement `none`) or cannot be read from the resume gets `score: null`, is left out and the remaining weights are rescaled. `overall` is the rounded weighted average of the applicable criteria, or null if none apply.
- required/preferred score = matched / total x 100 (case-insensitive, with a small alias list). experience = min(100, years found / years required x 100), years estimated from the listed periods. education = 100 if the highest degree found meets the requirement, 60 if one level below, 30 if two below, otherwise 0.
- Only job-related criteria are used. Names, photos, contact details and demographic data are never part of the input. The score never changes an application status and nobody is rejected automatically.
- `analysis.review_points` lists what the recruiter should check (unverified resume, low extraction confidence, missing skills that may use other names, unreadable experience or education).
`POST /ai/resume-analysis` is an alias that computes only `analysis`; the matching result already contains it.

- `GET /applications/{id}/match` -> `{ data: Match | null }`
- `POST /ai/candidate-matching` body `{ application_id }` -> 202 `{ data: Match }` (status processing; keeps an existing override); 409 if already running. Body `{ job_id }` -> 202 `{ data: { queued } }` (queues every open application of the job that has no completed or running match; hired, rejected and withdrawn are skipped).
- `PUT /applications/{id}/match/override` body `{ level (strong|partial|weak), reason (required, max 500) }` -> `{ data: Match }`; 409 unless the match is completed. The override is the recruiter's own assessment shown next to the AI score; it changes nothing else.
- `DELETE /applications/{id}/match/override` -> `{ data: Match }`
- `GET /jobs/{id}/ranking` -> `{ data: { job: {id, title}, weights, rows: [{ application_id, applicant: {name, email}, status, match: null | { status, overall, level, matching_skills_count, missing_skills_count, override_level } }] } }`, completed matches first by `overall` descending, then the rest by id. The "blind review" option (hide names and emails) is a frontend setting.

## Profile (F8)
- `GET /profile` -> `{ data: { user: {id, name, email, role}, profile } }`. `profile` fields by role: applicant `phone, location, headline`; recruiter `phone, location, company, job_title`; admin `phone, location`.
- `PUT /profile` body `{ name (required, max 100), phone? (7-20 chars: digits + ( ) - space), location? (max 100), headline? (max 120), company? (max 100), job_title? (max 100) }` -> same shape as GET. Email and role cannot be changed here.
- `PUT /profile/password` body `{ current_password, password (min 8, different from current), password_confirmation }` -> 200; 422 `{ errors: { current_password: [...] } }` if the current password is wrong. The backend must also sign out the user's other sessions.

## Sign-in throttling (F10)
`POST /login` is rate limited per email (and per IP). After 5 failed attempts the server answers `429` with the header `Retry-After: <seconds>` and `{ message, retry_after }`, and keeps answering 429 until the time has passed (the mock uses 30 seconds; the backend uses Laravel's rate limiter, 5 attempts per minute per email + IP). The same applies to `POST /forgot-password` and `POST /register`. The SPA locks the sign-in form with a countdown and unlocks it by itself. Wrong credentials are always a generic 422 "These credentials do not match our records." that never reveals whether the email exists. `POST /forgot-password` always answers 200 with a generic message, whether or not the email is registered.
Session expiry: any `401` from an authenticated call makes the SPA return to the sign-in page with the notice "Your session expired".

## Authentication (B2) - what the real backend does
Cookie sessions (Laravel Sanctum SPA mode). The SPA first calls `GET /sanctum/csrf-cookie`, then sends the `X-XSRF-TOKEN` header (axios does this automatically with `withCredentials`). Auth endpoints only work for requests from a stateful domain (`SANCTUM_STATEFUL_DOMAINS`); otherwise `400 { message: "Sign in from the web application." }`. Sessions expire after 120 minutes of inactivity; any `401` makes the SPA return to sign-in.

User object everywhere: `{ id, name, email, role, email_verified_at (ISO 8601 or null), is_active }`.
- `POST /register` `{ name, email, password (8-64), password_confirmation }` -> 201 `{ data: User }` and the person is signed in. Always an applicant; `role` in the body is ignored. Emails are lowercased and unique (case-insensitive). A verification email is sent; if sending fails, registration still succeeds.
- `POST /login` `{ email, password }` -> 200 `{ data: User }`. Wrong password or unknown email: the same `422 { message, errors: { email: ["These credentials do not match our records."] } }`. After 5 wrong attempts for one email + IP within 60 s (or 20 per IP) the answer is `429 { message: "Too many sign-in attempts. Try again in N seconds.", retry_after: N }` with header `Retry-After: N`, until the time has passed, even for the right password. A correct password on a deactivated account: `403 { message: "Your account has been deactivated. Contact an administrator." }`.
- `POST /logout` -> 204. `GET /user` -> `{ data: User }`, 401 when signed out, 403 (and the session is ended) when the account was deactivated.
- `POST /forgot-password` `{ email }` -> always 200 `{ message }`, whether or not the email exists. The email link opens `FRONTEND_URL/reset-password/{token}?email=...`.
- `POST /reset-password` `{ token, email, password, password_confirmation }` -> 200, or `422 { errors: { email: ["This password reset link is invalid or has expired."] } }`. Success signs the user out everywhere.
- `GET /email/verify/{id}/{hash}` (signed link from the email) verifies the address and redirects to `FRONTEND_URL/login?verified=1`, or `?verified=invalid` (wrong hash) or `?verified=expired` (bad signature). `POST /email/verification-notification` (signed in) -> 202, or 200 if already verified. Applicants can browse while unverified; applying requires a verified email (enforced with the `verified` middleware in B3).
- `GET /profile`, `PUT /profile`, `PUT /profile/password`: as in the Profile section. Changing the password signs out all other sessions.

Other status codes: 403 `{ message: "This action is unauthorized." }` for a wrong role, 404 `{ message: "Not found." }`, 419 CSRF mismatch, 429 `{ message, retry_after }` for any rate limit (API default 120 requests per minute per user).
Every security-relevant action is written to `audit_logs`: `auth.register`, `auth.login`, `auth.login_failed`, `auth.login_blocked`, `auth.lockout`, `auth.logout`, `auth.password_reset_requested`, `auth.password_reset`, `auth.password_changed`, `auth.email_verified`, `profile.updated` (never passwords or tokens).
Mail goes to the log file (`MAIL_MAILER=log`) until Mailpit and the mail queue arrive in B6.

## Jobs and applications (B3) - what the real backend does
Request and response shapes are the ones in the F2, F3a and F3b sections. Rules the backend adds or makes strict:

**Visibility and 404.** Anything the caller may not see is answered with `404 { message: "Not found." }`, never 403, so ids cannot be probed. Applicants see published jobs before their deadline and their own applications. Recruiters see their own jobs (every status) and the applications to them. Admins can read every job but cannot apply or manage applications (403). A route used with the wrong role is `403 { message: "This action is unauthorized." }`. Applicants never receive `applications_count`.

**Jobs.** `GET /jobs?search=&category_id=&employment_type=&location=&status=&page=&per_page=` (per_page 1-50, default 8, newest first). `search` matches the title, the description or any skill name; `%` and `_` are matched literally; an unknown `employment_type` or `status` value returns no results; `status` is ignored for applicants. `POST /jobs` always creates a draft owned by the caller (`recruiter_id`, `status` and `published_at` in the body are ignored). Validation: title max 150; description 20-10000; `category_id` must be an active category; 1-30 required skills and up to 30 preferred skills, each max 80 characters, trimmed and de-duplicated ignoring case, and a skill cannot be both required and preferred; `min_experience_years` 0-50; `positions` 1-1000; `deadline` `YYYY-MM-DD`, today or later (also on update). `PATCH /jobs/{id}/publish` body `{ published: bool }`; publishing a job whose deadline has passed is `422 { errors: { deadline: ["Update the deadline before publishing."] } }`. `DELETE` is a soft delete; applications to the job stay visible to its recruiter.

**Applying.** `POST /applications` checks in this order: validation (422), role (403), verified email (`403 { message: "Verify your email address before applying." }`), job is open (`422 { message: "This job is not accepting applications." }`), resume belongs to the caller and has `parse_status = parsed` (`422 { errors: { resume_id: ["Choose one of your parsed resumes."] } }`), no earlier application for the same job including withdrawn ones (`409 { message: "You have already applied for this job." }`). The unique index also catches two simultaneous requests. A snapshot of the resume details is stored with the application so later edits do not change what the recruiter evaluates.

**Status changes.** Allowed moves are `ApplicationStatus::next()`: submitted -> under_review -> shortlisted -> interview_scheduled -> interview_completed -> for_final_evaluation -> offered -> hired, and rejected from any status that is not hired, rejected or withdrawn. Anything else is `422 { errors: { status: ["That status change is not allowed from the current status."] } }`. The check and the update run in one transaction with the row locked. Every change writes an `application_status_histories` row (previous status, new status, who, remarks max 500, time) that is never edited. Withdraw is allowed while submitted, under_review, shortlisted or interview_scheduled, otherwise `409 { message: "This application can no longer be withdrawn." }`.

**Notes** are private to the recruiter who owns the job; applicants get 403 on the notes routes and never receive notes in any response. Note text is not copied into the audit log.

**Events** (listeners arrive with notifications and email in B6): `ApplicationSubmitted`, `ApplicationStatusChanged` (from, to, actor, remarks), `ApplicationWithdrawn`.
**Audit actions:** `job.created`, `job.updated`, `job.published`, `job.unpublished`, `job.deleted`, `application.submitted`, `application.status_changed`, `application.withdrawn`, `application.note_added`.
Developer note: with `APP_DEBUG=true` error responses include a stack trace. `APP_DEBUG` must be `false` outside local development.

## Resumes (B4) - what the real backend does
Shapes are the ones in the F3a section. Rules the backend adds or makes strict:

**Upload** `POST /resumes/upload` (multipart field `file`, applicants only, 10 per minute). The type is decided from the content, not from the name or the browser's claim: a `.pdf` must contain a PDF header, a `.docx` must be a real zip containing `[Content_Types].xml` and `word/document.xml` (entry count and total size are limited against zip bombs). `422 { errors: { file: [...] } }` with one of: "Choose a file to upload.", "Only PDF and DOCX files are accepted.", "This file is empty.", "The file must be 5 MB or smaller." (the limit is the `uploads.max_resume_kb` setting, 5120 by default, never more than 10240), "This file looks damaged or is not a real PDF or Word document.", "You already uploaded this file." (same SHA-256), "You can keep up to 10 resumes. Delete one to upload another." PHP's own limits (`upload_max_filesize`, `post_max_size`) must be at least 6 MB and 10 MB. Files are stored on the private disk as `resumes/{user id}/{random uuid}.{pdf|docx}` and are never served from a public URL. Success is `201 { data: Resume }` with `parse_status: "pending"`.

**Reading the file** runs in the queue (`ParseResumeJob`, no retries; a bad file is reported on the resume). A queue worker must be running (`php artisan queue:work`) unless `QUEUE_CONNECTION=sync`. Statuses: `pending`, `processing`, `parsed`, `failed`. Failure messages (shown to the applicant): no readable text (scanned image), password-protected PDF, too many pages (over 40), damaged file, file missing. Text comes from `smalot/pdfparser` and PHPWord; details come from the rule-based extractor `rules-v1`; `confidence` is 0-1. Extractions stuck in `pending` or `processing` for 15 minutes are marked failed by `resumes:recover-stale` (scheduled every 5 minutes) and can be restarted at once.

- `GET /resumes` -> `{ data: [Resume] }` (the caller's own, newest first). `GET /resumes/{id}` -> `{ data: Resume }`. Applicants see their own; a recruiter can read a resume only if an application to one of their jobs uses it, and then gets the file details with `extraction: null` (recruiters evaluate the snapshot stored with the application, never later edits). Anything else is 404; admins get 403.
- `POST /resumes/{id}/parse` -> 202 `{ data: Resume }` with status `pending`. 409 "This resume was already confirmed. Upload a new file to start again." when it was confirmed, 409 "This resume is already being processed." while a recent extraction is running.
- `PUT /resumes/{id}/extraction` body = the extraction fields (arrays trimmed and de-duplicated ignoring case, blank rows dropped, unknown keys ignored, `confidence` cannot be set) -> `{ data: Resume }` with `verified_at` set. 409 "This resume has not finished processing." unless `parse_status` is `parsed`; 422 `errors.email: ["Enter a valid email address."]`. Confirmed skills are also added to the applicant's profile skills (source `confirmed`, existing skills untouched).
- `DELETE /resumes/{id}` -> 204; the file and the row are removed for good. 409 "This resume is attached to an application and cannot be deleted." (also after the application was withdrawn or deleted).
- `GET /resumes/{id}/file` (owner, or a recruiter with an application using it; 60 per minute) streams the original file as an attachment with `X-Content-Type-Options: nosniff` and `Cache-Control: private, no-store`. 404 `{ message: "The file is no longer available." }` if the file is gone. A recruiter's download is written to the audit log (`resume.downloaded`); the owner's is not.

The raw extracted text and the storage path are never returned by any endpoint. Audit actions: `resume.uploaded`, `resume.extraction_confirmed`, `resume.deleted`, `resume.downloaded`. Resume contents are not copied into the audit log.

## Candidate matching (B5) - what the real backend does
Shapes and scoring rules are the ones in the F7 section. The scoring is implemented by `CandidateMatcher` (rules); the language model only writes `analysis.summary` and `explanation` (see `docs/ai.md`).

- All routes are recruiter-only (applicants and admins get 403), except `GET /ai/status` (admin and recruiter). Applications and jobs that are not the caller's own return 404 on the `GET`, `PUT`, `DELETE` routes.
- `GET /applications/{id}/match` -> `{ data: Match | null }`.
- `POST /ai/candidate-matching` (10 per minute) body `{ application_id }` -> 202 `{ data: Match }` (an analysis runs in the queue, so the status may still be `pending`; clients poll `GET /applications/{id}/match`). 409 "The analysis is already running." while a run is in progress (a run older than 15 minutes counts as stuck and may be restarted). 422 `errors.application_id: ["Application not found."]` for an application that is not yours. Body `{ job_id }` -> 202 `{ data: { queued } }`: queues every application of the job that is not hired, rejected or withdrawn and has no finished or running analysis (failed ones are retried). Exactly one of the two ids must be given.
- `POST /ai/resume-analysis` is an alias of the application form above.
- `PUT /applications/{id}/match/override` `{ level: strong|partial|weak, reason (required, max 500) }` -> `{ data: Match }` with `override: { level, reason, by, at }`; 409 "Run the AI analysis before adding your own assessment." unless the analysis is completed. `DELETE` removes it. An assessment never changes the application status, and it is kept when the analysis is run again. Both are written to the audit log (`match.override_set` with level and reason, `match.override_cleared`).
- `GET /jobs/{id}/ranking` -> `{ data: { job: {id, title}, weights, rows: [{ application_id, applicant: {name, email}, status, match: null | { status, overall, level, matching_skills_count, missing_skills_count, override_level } }] } }`. Rows with a finished analysis come first by `overall` descending (ties by application id), then the rest. An analysis that is running is not ranked by an older score. "Blind review" (hiding names and emails) is a frontend setting.
- `GET /ai/status` -> `{ data: { enabled, reachable, model, model_installed, message } }`. It never includes the server address.
- Scoring weights and thresholds come from `system_settings` (`matching.weights`, `matching.thresholds`); invalid values fall back to the defaults (45/15/25/15 and 75/50). `model` is `rules-v1` when the rule-based text was used, otherwise the Ollama model name.
Audit actions: `match.run`, `match.override_set`, `match.override_cleared`.

## Interviews and AI interviews (B6a) - what the real backend does
Shapes are the ones in the F4a and F4b sections.

**Schedule.** `start` and `end` are local wall-clock strings `YYYY-MM-DDTHH:mm` in the application timezone (Asia/Manila). Rules: the start must be in the future; the end after the start on the same day; at most 8 hours; no overlap for the recruiter and none for the applicant across all of their applications (409). A clash with the same recruiter's own interview reads "... already has an interview during this time (10:00-11:00)." / "You already have an interview during this time (10:00-11:00)."; a clash with another recruiter's interview reads "<name> already has another interview during this time." with no time and no details. Back-to-back interviews are fine and cancelled ones block nothing. Every create and reschedule locks the recruiter's and the applicant's user rows in a fixed order and checks inside the transaction, so two simultaneous bookings cannot both succeed.
- `GET /interviews?from=&to=` (by start date, inclusive, newest first limit 500) and `GET /interviews?upcoming=1&limit=5` (scheduled, not ended, soonest first, max 20). Recruiters see the interviews they booked (with `applicant` and `attendance`); applicants see those of their own applications and never receive `attendance` or `applicant`. Admins get 403.
- `POST /interviews` `{ application_id, start, end, type (video|phone|in_person), instructions? (max 1000) }` (recruiter) -> 201. Only `shortlisted` or `interview_scheduled` applications of the recruiter's own jobs can be scheduled, otherwise `422 errors.application_id: ["Only shortlisted applications can be scheduled for an interview."]` (the same answer for an application that is not theirs). Scheduling a shortlisted application moves it to `interview_scheduled` and writes a history row ("Interview scheduled for YYYY-MM-DD HH:mm.", changed by the recruiter).
- `PUT /interviews/{id}` (reschedule, resets attendance), `PATCH /interviews/{id}/cancel` `{ reason? (max 300) }` (the application status is not changed), `PATCH /interviews/{id}/attendance` `{ attendance: attended|no_show|pending }` (422 until the interview day has arrived). 409 "Only scheduled interviews can be changed.", "This interview is already cancelled." and "Attendance can only be recorded for scheduled interviews." for interviews that are not scheduled. Other recruiters' interviews are 404, applicants 403.

**AI interview.** One session per application (409 if one exists). Sessions: `generating`, `generation_failed`, `ready`, `in_progress`, `submitted`, `abandoned`; `evaluation_status`: `none`, `pending`, `processing`, `completed`, `failed`. Generation and evaluation run in the queue (clients poll `GET /interview-sessions/{id}`; a task older than 15 minutes counts as stuck and may be restarted).
- `POST /ai/interview/generate` `{ application_id, technical_count 0-6, behavioral_count 0-6 }` (recruiter, 10 per minute; total 1-8, 422 `errors.total`) -> 202 with the session. 422 for a closed (hired, rejected, withdrawn) application. The AI writes questions from the job description only (never the applicant). Questions that touch age, gender, marital or family status, religion, race, nationality, health, disability, pregnancy or politics are discarded, and job-based template questions fill any gap, so generation does not depend on the AI.
- `GET /interview-sessions?application_id=` and `GET /interview-sessions/{id}`. Recruiters get the full session (questions, answers, evaluation). Applicants get `{ id, application_id, job: {title}, status, question_count, answered_count }` and only for sessions that are `ready` or later (404 before). `DELETE /interview-sessions/{id}` -> 204 only while `ready` or `generation_failed`. `PUT /interview-sessions/{id}/review` `{ comment? (max 1000) }` for finished (`submitted`, `abandoned`) sessions; the comment is not copied into the audit log.
- Applicant, one go with no way back: `POST .../start` (only from `ready`; returns `{ data, question }`), `POST .../answers` `{ question_id, answer (1-2000) }` -> `{ data: { done, question, answered_count } }` (only the current question; 409 otherwise; a short answer of under 20 words earns a follow-up, at most 2 per interview, written by rule and never a follow-up to a follow-up), `POST .../submit` (all questions answered; queues the evaluation), `POST .../abandon` (safe to repeat; ends an interview that is in progress). A session left in progress for 2 hours is ended by `interviews:abandon-stale` (scheduled every 5 minutes; setting `interview.session_timeout_minutes`). Every step takes a lock on the session so a double click cannot create double answers.
- `POST /ai/interview/evaluate` `{ session_id }` (recruiter, 10 per minute) re-runs a failed evaluation; 409 unless the session is `submitted`, not already running and not already `completed`.
- **Evaluation:** each answer is scored 1-5 on relevance, technical accuracy (technical questions and their follow-ups only), problem-solving, communication and completeness. The AI receives only the job title, the question and the answer with emails, links and phone numbers removed, never a name. Averages, strengths, concerns and suggestions are computed by rules. A summary that names a personal trait the applicant did not write is replaced. An answer the AI cannot score has `scores: null` and is flagged in `concerns`. **If the AI is off or unreachable, or no answer can be scored, the evaluation is `failed`: no scores are invented.** The transcript stays available and the evaluation can be run again. Applicants never receive an evaluation. Nothing in this module changes an application status.
Events (listeners arrive with notifications in B6b): `InterviewScheduled`, `InterviewRescheduled`, `InterviewCancelled`, `AiInterviewReady`, `AiInterviewSubmitted`, `AiInterviewAbandoned`.
Audit actions: `interview.scheduled`, `interview.rescheduled`, `interview.cancelled`, `interview.attendance_recorded`, `ai_interview.generated`, `ai_interview.discarded`, `ai_interview.started`, `ai_interview.submitted`, `ai_interview.abandoned`, `ai_interview.evaluation_requested`, `ai_interview.reviewed`.

## Notifications, email and real-time (B6b) - what the real backend does
**Endpoints** (any signed-in role, always the caller's own):
- `GET /notifications?unread=1&page=&per_page=` (per_page 1-50, default 10, newest first) -> `{ data: [{ id, type, title, body, data, read_at, created_at }], meta: { current_page, last_page, per_page, total, unread_count } }`. `id` is a UUID string. `unread_count` counts every unread notification, not just the page.
- `PATCH /notifications/{id}/read` -> `{ data: Notification }` (idempotent; someone else's or an unknown id is 404). `POST /notifications/read-all` -> `{ data: { updated } }`.

**Who is notified** (in-app always; email where marked). `data` holds ids only: `application_id`, `job_id`, `interview_id`, `session_id`, and `status` for status changes.
| Event | Recipient | `type` | Email |
|---|---|---|---|
| Application submitted | recruiter of the job | `application_submitted` | no |
| | applicant (confirmation) | `application_received` | yes |
| Status changed by a recruiter (including offered, hired, rejected; the recruiter's remarks are appended) | applicant | `application_status_changed` | yes |
| Application withdrawn | recruiter | `application_withdrawn` | no |
| Interview booked / rescheduled / cancelled | applicant | `interview_scheduled` / `interview_rescheduled` / `interview_cancelled` | yes |
| Interview reminder, 24 hours and 1 hour before | applicant | `interview_reminder` | yes |
| | recruiter | `interview_reminder` | no |
| AI interview ready | applicant | `ai_interview_invited` | yes |
| AI interview submitted / left early | recruiter | `ai_interview_submitted` / `ai_interview_abandoned` | no |
Booking an interview for a shortlisted application also moves it to `interview_scheduled`; that move is announced only by the interview invitation (no second "status changed" notification). Notification text never contains private recruiter notes or AI scores.

**Reminders** (`interviews:send-reminders`, every 5 minutes; needs the scheduler): the 24-hour reminder goes out when an interview is between 3 and 24 hours away, the 1-hour reminder when it is under an hour away. An interview that was booked inside the window is not reminded about straight away. Each reminder is claimed with an atomic update, so overlapping runs send it once. Rescheduling resets both. Cancelled and past interviews get none. Times are Asia/Manila wall-clock.

**Email.** One reusable markdown template (`emails.notification`): subject = the notification title (collapsed to one line), the text, and a button that opens the same page the in-app notification does (`FRONTEND_URL` + path). The welcome message and the email verification are one email ("Welcome to RecruitAI: confirm your email"). Every notification email is queued and recorded in `email_logs` (`status` queued, sent or failed; `attempts`; `error`, a short safe message such as "Could not connect to the mail server."; server details only go to the log). Delivery is tried 4 times (1, 5 and 15 minutes apart); then `emails:retry-failed` (hourly) tries again for up to 48 hours, 12 attempts in all. An email for a deactivated or deleted user is dropped. **If the mail server is down the application keeps working** and the in-app notification is unaffected. Mail goes to Mailpit (`MAIL_MAILER=smtp`, port 1025, inbox at http://localhost:8025) in development.

**Real-time (Reverb).** Every notification is also broadcast on the private channel `App.Models.User.{id}` (only that user may join it), event `Illuminate\Notifications\Events\BroadcastNotificationCreated`, payload `{ id, type, title, body, data, read_at, created_at }`. Channel authorisation: `POST /api/broadcasting/auth` (cookie session, `auth:sanctum`, active account). Start the server with `php artisan reverb:start` (port 8080). Browser wiring comes with the frontend integration; until then the bell polls every 15 seconds, so nothing is lost if Reverb is off.

**Safety rule:** a notification, email or broadcast failure is reported to the log and swallowed. It never breaks the action that caused it.
