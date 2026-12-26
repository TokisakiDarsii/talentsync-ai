# Running everything locally

`powershell -ExecutionPolicy Bypass -File .\dev.ps1` (in `backend`) opens one window for each of these:

| Window | Command | What it does | If it is not running |
|---|---|---|---|
| API | `php artisan serve` | the backend on port 8000 | nothing works |
| Queue worker | `php artisan queue:work` | reads resumes, writes AI text, sends email | resumes stay "Queued", emails and AI results never arrive. **Restart it after changing backend code** |
| Scheduler | `php artisan schedule:work` | interview reminders, stuck-task cleanup, email retries | no reminders; stuck tasks stay stuck |
| Reverb | `php artisan reverb:start` | live notifications | the bell updates every 15 seconds instead |
| Mailpit | `mailpit` | catches emails at http://localhost:8025 | emails go to `storage\logs\laravel.log` |

Also running: MySQL (port 3306) and Ollama (port 11434, optional). The frontend is separate (`npm run dev` in `frontend`).