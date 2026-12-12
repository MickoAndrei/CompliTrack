function Get-CompliTrackPushWorker([string]$RepoRoot) {
    $artisan = Join-Path $RepoRoot 'artisan'
    $pattern = '(?i)(?:^|\s)"?' + [regex]::Escape($artisan) + '"?\s+queue:work\s+--queue=push(?:\s|$)'
    Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" -ErrorAction Stop |
        Where-Object { $_.CommandLine -match $pattern }
}

function Start-CompliTrackPushWorker([string]$RepoRoot) {
    $pidFile = Join-Path $RepoRoot '.push-worker.pid'
    $logDir = Join-Path $RepoRoot 'logs'
    $worker = Get-CompliTrackPushWorker $RepoRoot | Select-Object -First 1
    if ($worker) {
        $workerId = $worker.ProcessId
        Write-Host "Push worker already running (PID $workerId)."
    } else {
        $artisan = Join-Path $RepoRoot 'artisan'
        $options = @{
            FilePath = 'php'
            ArgumentList = '"' + $artisan + '" queue:work --queue=push --sleep=1 --tries=3 --timeout=60 --no-interaction'
            WorkingDirectory = $RepoRoot
            WindowStyle = 'Hidden'
            RedirectStandardOutput = Join-Path $logDir 'push-worker.log'
            RedirectStandardError = Join-Path $logDir 'push-worker.err.log'
            PassThru = $true
        }
        $process = Start-Process @options
        if ($process.WaitForExit(1500)) {
            throw "Push worker exited during startup. Check $logDir\push-worker.err.log and $logDir\push-worker.log."
        }
        $workerId = $process.Id
        Write-Host "Started push worker (PID $workerId)."
    }
    $workerId | Set-Content -LiteralPath $pidFile
}
