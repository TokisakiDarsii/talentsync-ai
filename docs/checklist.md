# Development Checklist

Status: [ ] not started | [~] UI done against mocks | [x] done (frontend + backend + tests)

## Frontend (against MSW mocks)
- [x] F0 Scaffold, API client, mock layer, route skeleton
- [~] F1 Design system, role layouts, auth screens
- [~] F2 Jobs (recruiter manage / applicant browse + apply)
- [~] F3a Resume upload + extraction review, apply with a resume
- [~] F3b Application tracking: status timeline, notes, my applications
- [~] F4a Interview scheduling calendar (conflict prevention, reschedule, cancel, attendance)
- [~] F4b One-shot AI interview UI (applicant) and evaluation review (recruiter)
- [~] F4c Notification center
- [~] F5 Dashboards and reports

## Backendnpm test -- --run
- [x] B0 Laravel 13 project, Sanctum installed, MySQL + test database configured
- [x] B1 Migrations, models, factories, seeders (mark [x] when the tests pass)
- [x] B2 Auth, RBAC, audit log
- [x] B3 Jobs and applications
- [x] B4 Resumes and parsing
- [x] B5 Ollama client, analysis, matching
- [~] B6a Interview scheduling and AI interview (B6b notifications, email, Reverb and B6c dashboard, reports still to do)

## Integration and hardening
- [ ] I1 Remove MSW, connect everything, e2e checks
- [ ] H1 Security review, docs, deployment guide

A module is [x] only when UI, API, DB, validation and tests all exist.
