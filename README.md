# TalentSync AI

**AI-Powered Recruitment Management System**

![Project](https://img.shields.io/badge/Project-TalentSync%20AI-blue)
![Backend](https://img.shields.io/badge/Backend-Laravel%2012-red)
![Frontend](https://img.shields.io/badge/Frontend-React%2019-blue)
![AI](https://img.shields.io/badge/AI-Ollama-green)

TalentSync AI is a web-based recruitment management system designed to help organizations manage job postings, applicants, resumes, interviews, and recruitment activities in one platform.

It combines traditional recruitment workflows with locally hosted AI assistance for resume analysis, candidate matching explanations, and interview evaluation.

**Project Serial Code:** `TS-AI-2026-PSU-001`

---

## Table of Contents

- [Overview](#overview)
- [Features](#features)
- [Technology Stack](#technology-stack)
- [How AI Matching Works](#how-ai-matching-works)
- [System Requirements](#system-requirements)
- [Installation and Setup](#installation-and-setup)
- [Running the Application](#running-the-application)
- [Development Accounts](#development-accounts)
- [Testing](#testing)
- [Documentation](#documentation)
- [Project Structure](#project-structure)
- [Privacy and Security](#privacy-and-security)
- [Project Identification](#project-identification)

## Overview

TalentSync AI provides separate workspaces for three user roles:

- **Administrator:** Oversees users, recruitment activities, and system information.
- **Recruiter:** Manages job postings, reviews applicants, evaluates candidates, and schedules interviews.
- **Applicant:** Browses job opportunities, submits applications, manages resumes, and participates in interviews.

The system is designed to support recruitment workflows while keeping important decisions under human review.

## Features

### Recruitment Management
- Role-based dashboards for administrators, recruiters, and applicants.
- Job posting creation and management.
- Job browsing and application submission.
- Application status tracking and history.
- Recruiter notes and candidate review.

### Resume Management
- Resume upload and private storage.
- Resume text extraction and parsing.
- Resume review and verification.
- Resume viewing and downloading.
- Application-specific resume snapshots.

### AI-Assisted Recruitment
- Local AI integration through Ollama.
- Resume and job requirement analysis.
- Rule-based candidate matching and ranking.
- AI-generated candidate summaries and explanations.
- AI interview question generation.
- AI-assisted interview evaluation.

### Interviews and Notifications
- Interview scheduling and conflict prevention.
- Interview attendance tracking.
- Applicant interview sessions.
- Notification center.
- Real-time notification updates through Laravel Reverb.
- Email notifications and interview reminders.

### Reports and Analytics
- Recruitment dashboards.
- Application and hiring reports.
- Interview reports.
- Recruitment status analytics.
- CSV report exports.

## Technology Stack

| Component | Technology |
|---|---|
| Backend | Laravel 12 |
| Programming Language | PHP 8.2+ |
| Frontend | React 19 |
| Build Tool | Vite |
| Styling | Tailwind CSS 4 |
| Database | MySQL 8 |
| Authentication | Laravel Sanctum |
| Real-time Communication | Laravel Reverb, Laravel Echo, Pusher JS |
| AI Runtime | Ollama |
| AI Model | Qwen 2.5 3B |
| Resume Parsing | Smalot PDF Parser, PHPWord |
| Testing | PHPUnit, Vitest, React Testing Library |

## How AI Matching Works

TalentSync AI uses a combination of deterministic matching rules and locally hosted AI assistance.

**Candidate scores are calculated by the rule-based matching service.** The AI does not create, modify, or determine candidate scores or matching levels.

The AI is used to generate summaries and explanations based on permitted recruitment-related information.

The system is designed with safeguards:
- Candidate scoring is based on defined matching criteria.
- Personal identifying information is excluded from the AI analysis input.
- AI-generated explanations are validated.
- Rule-based fallback text is used when AI output fails validation or the AI service is unavailable.
- Recruiters retain responsibility for candidate assessments and hiring decisions.
- Applications are not automatically rejected based on AI scores.

## System Requirements

Before installation, prepare the following:

- PHP 8.2 or newer.
- Composer.
- Node.js and npm.
- MySQL 8.
- Git.
- Ollama (optional, for local AI features).
- Mailpit (optional, for local email testing).

For the recommended local AI model, allow approximately 2 GB of model storage:

```bash
ollama pull qwen2.5:3b
```

## Installation and Setup

### 1. Clone the repository

```bash
git clone https://github.com/TokisakiDarsii/talentsync-ai.git
cd talentsync-ai
```

### 2. Configure the backend

```bash
cd backend
composer install
```

Create your local environment file:

```powershell
Copy-Item .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

### 3. Configure the database

Create a MySQL database for the project.

Update the database settings in `backend/.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_database_username
DB_PASSWORD=your_database_password

APP_TIMEZONE=Asia/Manila
```

Use your own local database credentials. Never commit your `.env` file.

Run the migrations and seed development data:

```bash
php artisan migrate --seed
```

### 4. Install frontend dependencies

Open another terminal:

```powershell
cd C:\dev\recruitment-ats\frontend
npm install
```

If you cloned the project into another directory, use that directory instead.

### 5. Configure local AI (optional)

Install Ollama, then download the recommended model:

```bash
ollama pull qwen2.5:3b
```

Configure the AI settings in the backend environment:

```env
AI_ENABLED=true
OLLAMA_URL=http://127.0.0.1:11434
OLLAMA_MODEL=qwen2.5:3b
```

AI features can use rule-based fallback behavior when Ollama or the model is unavailable.

## Running the Application

The backend includes a local development launcher:

```powershell
cd backend
powershell -ExecutionPolicy Bypass -File .\dev.ps1
```

The launcher starts separate windows for the API, queue worker, scheduler, Reverb, and Mailpit when available.

The frontend runs separately:

```powershell
cd frontend
npm run dev
```

The local development services use these default addresses:

| Service | Address |
|---|---|
| Frontend | http://localhost:5173 |
| Backend API | http://localhost:8000 |
| Mailpit | http://localhost:8025 |
| Ollama | http://127.0.0.1:11434 |
| MySQL | 127.0.0.1:3306 |

Some optional services require separate installation and configuration.

## Development Accounts

The development seeder provides sample accounts:

| Role | Email |
|---|---|
| Administrator | admin@example.com |
| Recruiter | recruiter@example.com |
| Applicant | applicant@example.com |

**Development password:** `password`

These credentials are for local development and testing only. Change or disable sample credentials before any production deployment.

For production, the initial administrator is configured using `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD`. Use a strong password of at least 12 characters.

## Testing

### Backend tests

```powershell
cd backend
php artisan test
```

### Frontend tests

```powershell
cd frontend
npm test -- --run
```

### Frontend production build

```powershell
npm run build
```

### Frontend lint

```powershell
npm run lint
```

## Documentation

Additional project documentation:

| Document | Description |
|---|---|
| [Local Setup Guide](docs/running-locally.md) | Local services and development instructions |
| [AI Documentation](docs/ai.md) | Local AI setup, matching rules, and safeguards |
| [Database Design](docs/database.md) | Database structure and design decisions |
| [API Contract](docs/api-contract.md) | API endpoints and response conventions |
| [System Design](docs/design.md) | Application design and architecture |
| [Development Checklist](docs/checklist.md) | Implementation and validation progress |
| [Project Identity](docs/project-identity.md) | Project name and serial code |

## Project Structure

```text
talentsync-ai/
├── backend/        # Laravel API and application services
├── frontend/       # React frontend application
├── docs/           # Project documentation
├── .gitignore
└── README.md
```

## Privacy and Security

TalentSync AI is designed with privacy and access control in mind.

- Role-based authorization for administrative, recruiter, and applicant functions.
- Private resume storage and controlled resume access.
- Protected application and interview information.
- Validation of user input and API requests.
- Audit logging for relevant system activities.
- Local AI processing through Ollama.

Deployment environments must be configured with secure credentials, HTTPS, appropriate database permissions, and production-safe application settings.

## Project Identification

**Project Name:** TalentSync AI

**Project Type:** AI-Powered Recruitment Management System

**Project Serial Code:** `TS-AI-2026-PSU-001`

**Project Year:** 2026

The serial code is an internally assigned project identifier. It is not an official copyright registration, patent number, or independent proof of ownership.

---

## License

No project-specific open-source license has been declared yet. All rights remain with the respective copyright holders unless a license is added to this repository.
