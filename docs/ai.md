# Local AI (B5)

The AI runs on your own machine through **Ollama**. No paid API, no data leaves the computer.

## Setup
1. Install Ollama and run `ollama pull qwen2.5:3b` (about 2 GB; fine for 8 GB RAM).
2. `php artisan ai:status` tells you what is missing. `.env` keys: `AI_ENABLED`, `OLLAMA_URL`, `OLLAMA_MODEL`. Admin settings (`ai.*` in `system_settings`) override them.
3. Run a queue worker (`php artisan queue:work`). Analyses run in the background, one at a time.
Expect 10-40 seconds per analysis on a CPU-only machine. Everything works without the AI; only the explanation text changes.

## What the AI does and does not do
- **Scores are calculated by rules** (`CandidateMatcher`) from skills, experience and education, with the weights shown to the recruiter. The AI never sets or changes a score or a level.
- The AI only writes a **summary** and an **explanation**. Both are checked: numbers must appear in the facts, skills must appear in the facts, no email or link, no wording about gender, age, religion, family, nationality or health, no pronouns. If a check fails, a rule-based text replaces it and the recruiter is told.
- **What the AI receives:** the job title and requirements, the candidate's skills, keywords, certifications, degrees, past job titles, years of experience, and the scores. **It never receives:** name, email, phone, location, school names, employer names, the resume summary or any free text.
- A recruiter can record their own assessment (with a reason) next to the AI score. Nothing changes an application's status automatically and nobody is rejected because of a score.
- If Ollama is off, slow or missing the model, the analysis still completes with rule-based text and a note.

## Safety
- Only a local address is accepted for Ollama (`localhost`, `127.0.0.1`, `::1`) unless `AI_ALLOW_REMOTE=true`. The address is never returned by an API.
- Timeouts, retries on server errors, strict JSON validation with one repair attempt, and a 30-second "service is down" shortcut so a batch does not hang.