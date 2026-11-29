$ErrorActionPreference = 'Stop'

$evidence = 'D:\YTautomation\laravel-6-analytics-intelligence\storage\app\testing\l6_real_analytics\http'
$l6 = 'D:\YTautomation\laravel-6-analytics-intelligence'
$l2 = 'D:\YTautomation\laravel-2-orchestrator'

# Secrets de test generes a la volée : jamais imprimes ni ajoutes au rapport.
$keyBytes = New-Object byte[] 32
[System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($keyBytes)
$appKey = 'base64:' + [Convert]::ToBase64String($keyBytes)
$sigBytes = New-Object byte[] 32
[System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($sigBytes)
$feedbackSecret = [BitConverter]::ToString($sigBytes).Replace('-', '').ToLowerInvariant()

$l6Db = Join-Path $evidence 'l6_http.sqlite'
$l2Db = Join-Path $evidence 'l2_http.sqlite'
foreach ($f in @($l6Db, $l2Db, (Join-Path $evidence 'l6_payload.json'), (Join-Path $evidence 'l2_seed.json'), (Join-Path $evidence 'http_scenarios_result.json'))) {
    if (Test-Path $f) { Remove-Item $f -Force }
}

$env:APP_ENV = 'local'
$env:APP_DEBUG = 'false'
$env:APP_KEY = $appKey
$env:CACHE_DRIVER = 'array'
$env:SESSION_DRIVER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:LOG_CHANNEL = 'stderr'
$env:DB_CONNECTION = 'sqlite_file'
$env:L6_SQLITE_FILE = $l6Db
$env:L6_ENABLED = 'false'
$env:L6_AUTO_APPLY = 'false'
$env:L6_FEEDBACK_ENABLED = 'true'
$env:L6_FEEDBACK_REQUIRE_SIGNATURE = 'true'
$env:L6_FEEDBACK_SECRET = $feedbackSecret
$env:L6_EXPORT_SECRET = $feedbackSecret
$env:L6_WRITE_GUARD = 'block'

$servers = @()
try {
    Push-Location $l6
    try {
        php artisan migrate --force --path=database/migrations/l6 2>&1 |
            Tee-Object -FilePath (Join-Path $evidence 'l6_migrate_isolated.txt') | Out-Null
        php (Join-Path $evidence 'l6_seed.php') 2>&1 |
            Tee-Object -FilePath (Join-Path $evidence 'l6_seed_result.txt') | Out-Null
    } finally {
        Pop-Location
    }

    $l6Server = Start-Process -FilePath 'php' `
        -ArgumentList @('-S', '127.0.0.1:8098', '-t', 'public', (Join-Path $evidence 'router.php')) `
        -WorkingDirectory $l6 -PassThru -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $evidence 'l6_server.out') `
        -RedirectStandardError (Join-Path $evidence 'l6_server.err')
    $servers += $l6Server

    $slowServer = Start-Process -FilePath 'php' `
        -ArgumentList @('-S', '127.0.0.1:8124', (Join-Path $evidence 'slow_router.php')) `
        -WorkingDirectory $l6 -PassThru -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $evidence 'slow_server.out') `
        -RedirectStandardError (Join-Path $evidence 'slow_server.err')
    $servers += $slowServer

    $ready = $false
    for ($i = 0; $i -lt 30; $i++) {
        try {
            $health = Invoke-WebRequest -Uri 'http://127.0.0.1:8098/health' -UseBasicParsing -TimeoutSec 2
            if ($health.StatusCode -eq 200) { $ready = $true; break }
        } catch {
            Start-Sleep -Milliseconds 500
        }
    }
    if (-not $ready) { throw 'Le serveur L6 local ne repond pas sur 127.0.0.1:8098.' }

    $env:DB_CONNECTION = 'sqlite'
    $env:DB_DATABASE = $l2Db
    $env:L2_L6_INTEGRATION_ENABLED = 'true'
    $env:L2_L6_EDITORIAL_INJECTION_ENABLED = 'true'
    $env:L6_BASE_URL = 'http://127.0.0.1:8098'
    $env:L6_EXPORT_SECRET = $feedbackSecret
    $env:L6_FEEDBACK_SECRET = $feedbackSecret
    $env:L2_L6_TIMEOUT_SECONDS = '5'
    $env:L2_L6_HTTP_RETRY = '1'
    $env:L2_L6_SIGNATURE_TTL_SECONDS = '300'

    Push-Location $l2
    try {
        php artisan migrate --force 2>&1 |
            Tee-Object -FilePath (Join-Path $evidence 'l2_migrate_isolated.txt') | Out-Null
        php (Join-Path $evidence 'l2_seed.php') 2>&1 |
            Tee-Object -FilePath (Join-Path $evidence 'l2_seed_result.txt') | Out-Null
        php (Join-Path $evidence 'http_scenarios.php') 2>&1 |
            Tee-Object -FilePath (Join-Path $evidence 'http_scenarios_result.txt')
        $code = $LASTEXITCODE
    } finally {
        Pop-Location
    }

    if ($code -ne 0) { throw "Scenarios HTTP : $($code) echec(s). Voir http_scenarios_result.json." }
    Write-Output 'Scenarios HTTP locaux : OK.'
} finally {
    foreach ($server in $servers) {
        if ($server -and -not $server.HasExited) {
            Stop-Process -Id $server.Id -Force -ErrorAction SilentlyContinue
        }
    }
}
