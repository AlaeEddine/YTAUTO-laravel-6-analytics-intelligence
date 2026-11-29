# =============================================================================
#  YTautomation L6 - installation des taches Windows (demarrage automatique)
#  Taches creees (n'altere PAS celles de L1-L5) :
#   - YTautomation-L6-Worker-Default : queue l6-default (synchronisations API)
#   - YTautomation-L6-Worker-CPU      : queue l6-cpu (analyses lourdes isolees)
#   - YTautomation-L6-Scheduler        : schedule:run toutes les 60 s
# =============================================================================
param(
    [string]$AppPath = "D:\YTautomation\laravel-6-analytics-intelligence"
)

$ErrorActionPreference = "Stop"

$workers = @(
    @{ Name = "YTautomation-L6-Worker-Default"; Queue = "l6-default"; Desc = "Worker L6 (sync API Analytics/Reporting)" },
    @{ Name = "YTautomation-L6-Worker-CPU";    Queue = "l6-cpu";     Desc = "Worker L6 CPU (analyses images/videos, isole)" }
)

foreach ($worker in $workers) {
    $script = Join-Path $AppPath "deploy\workers\l6-worker.ps1"
    if (Get-ScheduledTask -TaskName $worker.Name -ErrorAction SilentlyContinue) {
        Write-Host "Tache $($worker.Name) deja presente : mise a jour."
        Unregister-ScheduledTask -TaskName $worker.Name -Confirm:$false
    }
    $action = New-ScheduledTaskAction -Execute "powershell.exe" `
        -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$script`" -AppPath `"$AppPath`" -Queue `"$($worker.Queue)`""
    $settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
        -RestartCount 5 -RestartInterval (New-TimeSpan -Minutes 1) -ExecutionTimeLimit ([TimeSpan]::MaxValue)
    $principal = New-ScheduledTaskPrincipal -UserId $env:USERNAME -LogonType Interactive -RunLevel Highest

    Register-ScheduledTask -TaskName $worker.Name -Action $action `
        -Trigger (New-ScheduledTaskTrigger -AtLogOn), (New-ScheduledTaskTrigger -AtStartup) `
        -Settings $settings -Principal $principal -Description $worker.Desc | Out-Null
    Start-ScheduledTask -TaskName $worker.Name
    Write-Host "Tache installee et demarree : $($worker.Name)"
}

# Scheduler L6
$schedulerScript = Join-Path $AppPath "deploy\workers\l6-scheduler.ps1"
if (Get-ScheduledTask -TaskName "YTautomation-L6-Scheduler" -ErrorAction SilentlyContinue) {
    Unregister-ScheduledTask -TaskName "YTautomation-L6-Scheduler" -Confirm:$false
}
$action = New-ScheduledTaskAction -Execute "powershell.exe" `
    -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$schedulerScript`" -AppPath `"$AppPath`""
$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit ([TimeSpan]::MaxValue)
$principal = New-ScheduledTaskPrincipal -UserId $env:USERNAME -LogonType Interactive -RunLevel Highest

Register-ScheduledTask -TaskName "YTautomation-L6-Scheduler" -Action $action `
    -Trigger (New-ScheduledTaskTrigger -AtLogOn), (New-ScheduledTaskTrigger -AtStartup) `
    -Settings $settings -Principal $principal `
    -Description "Scheduler L6 - php artisan schedule:run toutes les 60 s" | Out-Null
Start-ScheduledTask -TaskName "YTautomation-L6-Scheduler"

Write-Host ""
Write-Host "Logs : $AppPath\storage\logs\l6-worker-*.log / l6-scheduler.log"
Write-Host "Arret propre : fichiers storage\framework\l6-worker-*-*.stop / l6-scheduler.stop"
