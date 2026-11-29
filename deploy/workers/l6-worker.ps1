# =============================================================================
#  YTautomation L6 - worker de queue supervise (PowerShell)
#  Parametre -Queue : l6-default (synchronisations API) OU l6-cpu (analyses
#  lourdes images/videos, volontairement isolees des synchronisations).
#  Boucle type supervisor : relance, verrou anti-double, journalisation.
# =============================================================================
param(
    [string]$AppPath = "D:\YTautomation\laravel-6-analytics-intelligence",
    [string]$Queue = "l6-default",
    [int]$SleepSeconds = 3
)

$ErrorActionPreference = "Continue"
$safeQueue = ($Queue -replace '[^a-zA-Z0-9\-]', '') # l6-default | l6-cpu
$lockFile = Join-Path $AppPath "storage\framework\l6-worker-$safeQueue.lock"
$stopFile  = Join-Path $AppPath "storage\framework\l6-worker-$safeQueue.stop"
$restartFile = Join-Path $AppPath "storage\framework\l6-worker-$safeQueue-restart"
$logFile   = Join-Path $AppPath "storage\logs\l6-worker-$safeQueue.log"

function Log([string]$message) {
    $line = "[{0}] {1}" -f (Get-Date -Format "yyyy-MM-dd HH:mm:ss"), $message
    Add-Content -Path $logFile -Value $line
}

if (Test-Path $lockFile) {
    $lockAge = (Get-Date) - (Get-Item $lockFile).LastWriteTime
    if ($lockAge.TotalMinutes -lt 2) { Log "Worker $safeQueue actif detecte. Sortie."; exit 1 }
    Log "Lock perime : reprise du worker $safeQueue."
}
Set-Content -Path $lockFile -Value $PID
Remove-Item $stopFile, $restartFile -ErrorAction SilentlyContinue

$timeout = if ($safeQueue -eq 'l6-cpu') { 900 } else { 300 }
Log "=== Worker L6 [$safeQueue] demarre (PID $PID) ==="

try {
    while ($true) {
        if (Test-Path $stopFile) { Log "Arret propre demande."; break }
        $restart = $false
        if (Test-Path $restartFile) { $restart = $true; Remove-Item $restartFile -ErrorAction SilentlyContinue }
        (Get-Item $lockFile).LastWriteTime = Get-Date

        $args = @("artisan", "queue:work", "l6-database", "--queue=$safeQueue", "--tries=3",
                  "--sleep=2", "--timeout=$timeout", "--max-time=3600")
        if ($restart) { $args += "--restart" }

        Log "Lancement : $php $($args -join ' ')"
        $proc = Start-Process -FilePath "php" -ArgumentList $args -WorkingDirectory $AppPath `
            -RedirectStandardOutput (Join-Path $AppPath "storage\logs\l6-worker-$safeQueue-out.log") `
            -RedirectStandardError  (Join-Path $AppPath "storage\logs\l6-worker-$safeQueue-err.log") `
            -PassThru -NoNewWindow
        $proc.WaitForExit()

        if ($proc.ExitCode -ne 0) {
            Log "queue:work termine avec le code $($proc.ExitCode) — backoff 15 s."
            Start-Sleep -Seconds 15
        } else {
            Start-Sleep -Seconds $SleepSeconds
        }
    }
}
finally {
    Remove-Item $lockFile -ErrorAction SilentlyContinue
    Log "=== Worker L6 [$safeQueue] arrete ==="
}
