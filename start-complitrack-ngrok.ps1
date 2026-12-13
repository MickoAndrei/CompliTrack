# SuppressAlreadyRunningWarning: set by start-complitrack.ps1. The main starter already started Laravel
# with the requested OPcache setting, so reusing that server is expected and should not warn.
# Standalone runs leave it off, so the warning still appears if you reuse an unknown server.
param([string]$Domain = 'undercook-ecosystem-detract.ngrok-free.dev', [switch]$EnableOpcache = $true, [switch]$SkipFrontendBuild, [switch]$SuppressAlreadyRunningWarning)
$ErrorActionPreference = 'Stop'
if ($Domain -notmatch '^[a-z0-9-]+\.(ngrok-free\.dev|ngrok\.app)$') { throw 'Use the hostname assigned to your ngrok account.' }
$repoRoot = $PSScriptRoot
. (Join-Path $repoRoot 'scripts/php-development-server.ps1')
$privateDir = Join-Path $repoRoot 'storage/app/private/ngrok'
New-Item -ItemType Directory -Force -Path $privateDir | Out-Null
$envPath = Join-Path $repoRoot '.env'
$envText = [IO.File]::ReadAllText($envPath)
foreach ($entry in @{ APP_URL="https://$Domain"; APP_DEBUG='false' }.GetEnumerator()) {
    $pattern = '(?m)^'+[regex]::Escape($entry.Key)+'=[^\r\n]*'
    if ([regex]::IsMatch($envText, $pattern)) { $envText = [regex]::Replace($envText, $pattern, ($entry.Key+'='+$entry.Value)) }
    else { $envText += "`r`n"+$entry.Key+'='+$entry.Value }
}
[IO.File]::WriteAllText($envPath, $envText)
Push-Location $repoRoot
try {
    if (-not $SkipFrontendBuild) {
        & npm.cmd run build
        if ($LASTEXITCODE -ne 0) { throw 'Could not build the frontend assets for ngrok.' }
    } elseif (-not (Test-Path -LiteralPath (Join-Path $repoRoot 'public/build/manifest.json'))) {
        throw 'Frontend build is missing. Run start-complitrack.ps1 -RebuildFrontend.'
    }
    & php artisan config:clear
    if ($LASTEXITCODE -ne 0) { throw 'Could not clear Laravel configuration.' }
    if (-not (Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue)) {
        $appProcess = Start-CompliTrackPhpServer -RepoRoot $repoRoot -EnableOpcache ([bool]$EnableOpcache)
        $appProcess.Id | Set-Content -LiteralPath (Join-Path $privateDir 'laravel.pid')
    } elseif ($EnableOpcache) {
        if ($SuppressAlreadyRunningWarning) {
            Write-Host 'Laravel already running on port 8000; reusing it.'
        } else {
            Write-Warning 'Port 8000 is already running; its PHP settings were not changed. OPcache applies when this script starts a new server.'
        }
    }
    if (-not (Get-NetTCPConnection -LocalPort 8080 -State Listen -ErrorAction SilentlyContinue)) {
        $savedAppUpstream = $env:COMPLITRACK_APP_UPSTREAM
        $savedRealtimeUpstream = $env:COMPLITRACK_REALTIME_UPSTREAM
        try {
            $env:COMPLITRACK_APP_UPSTREAM = 'http://127.0.0.1:8000'
            $env:COMPLITRACK_REALTIME_UPSTREAM = 'http://127.0.0.1:4000'
            $proxy = Start-Process -FilePath (Get-Command node).Source -ArgumentList @('realtime/src/devProxy.js') -WorkingDirectory $repoRoot -WindowStyle Hidden -PassThru
            $proxy.Id | Set-Content -LiteralPath (Join-Path $privateDir 'proxy.pid')
        } finally {
            $env:COMPLITRACK_APP_UPSTREAM = $savedAppUpstream
            $env:COMPLITRACK_REALTIME_UPSTREAM = $savedRealtimeUpstream
        }
    }
    if (Get-Process ngrok -ErrorAction SilentlyContinue) {
        try {
            $existing = Invoke-RestMethod -Uri 'http://127.0.0.1:4040/api/tunnels' -TimeoutSec 2
            if (@($existing.tunnels | Where-Object { $_.public_url -eq "https://$Domain" }).Count -gt 0) {
                Write-Output "ngrok is already running for https://$Domain."
                return
            }
        } catch { }
        throw 'An ngrok agent is already running with a different or unavailable endpoint. Check it before starting another agent.'
    }
    $agent = Start-Process -FilePath (Get-Command ngrok).Source -ArgumentList @('http','8080',"--domain=$Domain",'--inspect=false','--log=stdout','--log-format=json') -WorkingDirectory $repoRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $privateDir 'agent.log') -RedirectStandardError (Join-Path $privateDir 'agent.err.log')
    $agent.Id | Set-Content -LiteralPath (Join-Path $privateDir 'agent.pid')
    # A started process may exit immediately (for example, on invalid flags or authentication failure).
    # Confirm the expected public endpoint is registered before reporting success.
    $ready = $false
    $deadline = (Get-Date).AddSeconds(30)
    do {
        Start-Sleep -Milliseconds 500
        $agent.Refresh()
        if ($agent.HasExited) {
            $errorLog = Join-Path $privateDir 'agent.err.log'
            $agentError = if (Test-Path -LiteralPath $errorLog) { Get-Content -LiteralPath $errorLog -Raw -ErrorAction SilentlyContinue } else { '' }
            Remove-Item -LiteralPath (Join-Path $privateDir 'agent.pid') -Force -ErrorAction SilentlyContinue
            if ($agentError -match 'ERR_NGROK_334') {
                throw "ngrok cannot start https://$Domain because that endpoint is already online (ERR_NGROK_334). Stop the other agent using this domain, including on other computers, and retry."
            }
            throw "ngrok exited before the tunnel became ready. Check $privateDir\agent.err.log and agent.log."
        }
        try {
            $tunnels = Invoke-RestMethod -Uri 'http://127.0.0.1:4040/api/tunnels' -TimeoutSec 2
            $ready = @($tunnels.tunnels | Where-Object { $_.public_url -eq "https://$Domain" }).Count -gt 0
        } catch {
            # The agent may still be starting its local API.
        }
    } while (-not $ready -and (Get-Date) -lt $deadline)
    if (-not $ready) {
        Stop-Process -Id $agent.Id -ErrorAction SilentlyContinue
        throw "ngrok did not register https://$Domain within 30 seconds. Check $privateDir\agent.err.log and agent.log."
    }
    Write-Output "ngrok started for https://$Domain (PID $($agent.Id)). Request inspection is disabled."
} finally { Pop-Location }
