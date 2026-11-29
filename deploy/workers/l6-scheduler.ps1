# =============================================================================
#  YTautomation L6 - scheduler (PowerShell)
#  Execute `php artisan schedule:run` toutes les 60 s, comme l'automatisation
#  des couches L1-L4. Sans verrou de double execution (Start-Process attendu).
# =============================================================================
param(
    [string]$AppPath = "D:\YTautomation\laravel-6-analytics-intelligence"
)

$ErrorActionPreference = "Continue"
$stopFile  = Join-Path $AppPath "storage\framework\l6-scheduler.stop"
$logFile   = Join-Path $AppPath "storage\logs\l6-scheduler.log"

function Log([string]$message) {
    $line = "[{0}] {1}" -f (Get-Date -Format "yyyy-MM-dd HH:mm:ss"), $message
    Add-Content -Path $logFile -Value $line
}

Remove-Item $stopFile -ErrorAction SilentlyContinue
Log "=== Scheduler L6 demarre (PID $PID) ==="

while ($true) {
    if (Test-Path $stopFile) { Log "Arret propre demande."; break }

    # Ralentissement : artisan gere lui-meme la frequence reelle des taches.
    Push-Location $AppPath
    & php artisan schedule:run --no-interaction 2>&1 | ForEach-Object { Log $_ }
    Pop-Location

    Start-Sleep -Seconds 60
}

Log "=== Scheduler L6 arrete ==="
