# Starts everything the backend needs, each in its own window. Run it with:
#   powershell -ExecutionPolicy Bypass -File .\dev.ps1
$dir = $PSScriptRoot

function Start-Window($title, $command) {
    Start-Process powershell -ArgumentList '-NoExit', '-Command', "`$Host.UI.RawUI.WindowTitle = '$title'; Set-Location '$dir'; $command"
}

Start-Window 'API (port 8000)' 'php artisan serve'
Start-Window 'Queue worker (restart after changing code)' 'php artisan queue:work --sleep=1'
Start-Window 'Scheduler (reminders, cleanup)' 'php artisan schedule:work'
Start-Window 'Reverb (real-time)' 'php artisan reverb:start'

if (Get-Command mailpit -ErrorAction SilentlyContinue) {
    Start-Window 'Mailpit (http://localhost:8025)' 'mailpit'
} else {
    Write-Host 'Mailpit was not found on PATH, so emails go to storage\logs\laravel.log. Install it with: winget install axllent.mailpit'
}

Write-Host 'Started. Ollama normally runs in the background. Start the frontend separately: npm run dev (in the frontend folder).'