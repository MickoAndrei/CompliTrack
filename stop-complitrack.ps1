param([switch]$KeepNgrok)
$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $repoRoot

$laravelPidFile = Join-Path $repoRoot ".laravel.pid"
$vitePidFile = Join-Path $repoRoot ".vite.pid"
$realtimePidFile = Join-Path $repoRoot ".realtime.pid"
$schedulerPidFile = Join-Path $repoRoot ".scheduler.pid"

function Test-CompliTrackProcess([int]$processId) {
    try {
        $process = Get-CimInstance Win32_Process -Filter "ProcessId = $processId" -ErrorAction Stop
    } catch {
        Write-Warning "Could not verify PID $processId; leaving it running for safety."
        return $false
    }

    if (-not $process) { return $false }
    $commandLine = [string]$process.CommandLine
    return $commandLine.IndexOf($repoRoot, [StringComparison]::OrdinalIgnoreCase) -ge 0
}

function Stop-ProcessIfPresent([int]$processId) {
    try {
        Stop-Process -Id $processId -Force -ErrorAction Stop
    } catch {
        if (Get-Process -Id $processId -ErrorAction SilentlyContinue) {
            throw
        }
    }
}

function Stop-CompliTrackTree([int]$rootProcessId) {
    $processes = @(Get-CimInstance Win32_Process -ErrorAction Stop)
    $frontier = @($rootProcessId)
    $descendants = @()
    $seen = @{}
    $seen[$rootProcessId] = $true

    while ($frontier.Count -gt 0) {
        $nextFrontier = @()
        foreach ($parentId in $frontier) {
            foreach ($child in $processes | Where-Object { $_.ParentProcessId -eq $parentId }) {
                $childId = [int]$child.ProcessId
                if ($seen.ContainsKey($childId)) { continue }
                $seen[$childId] = $true
                $descendants += $childId
                $nextFrontier += $childId
            }
        }
        $frontier = $nextFrontier
    }

    for ($index = $descendants.Count - 1; $index -ge 0; $index--) {
        Stop-ProcessIfPresent $descendants[$index]
    }
    Stop-ProcessIfPresent $rootProcessId
    Start-Sleep -Seconds 1
}

function Stop-PidFile([string]$pidFile, [string]$tunnelProcess = '') {
    if (-not (Test-Path $pidFile)) {
        Write-Host "No PID file: $pidFile"
        return
    }

    $removePidFile = $true
    $processId = Get-Content $pidFile -ErrorAction SilentlyContinue
    if ($processId) {
        $parsedProcessId = 0
        if ([int]::TryParse([string]$processId, [ref]$parsedProcessId) -and $parsedProcessId -gt 0) {
            $proc = Get-Process -Id $parsedProcessId -ErrorAction SilentlyContinue
            $verified = $false
            if ($proc) {
                if ($tunnelProcess -eq 'agent' -or $tunnelProcess -eq 'proxy') {
                    try {
                        $info = Get-CimInstance Win32_Process -Filter "ProcessId = $parsedProcessId" -ErrorAction Stop
                        $command = [string]$info.CommandLine
                        if ($tunnelProcess -eq 'agent') {
                            $verified = $info.Name -ieq 'ngrok.exe' -and $command -match '(?i)\bhttp\s+8080\b' -and $command -match '(?i)--domain='
                        } else {
                            $verified = $info.Name -ieq 'node.exe' -and $command -match '(?i)(^|[\s"\\/])realtime[\\/]src[\\/]devProxy\.js(?:[\s"]|$)'
                        }
                    } catch {
                        Write-Warning "Could not verify tunnel PID $parsedProcessId; leaving it running."
                    }
                } else {
                    $verified = Test-CompliTrackProcess $parsedProcessId
                }
            }
            if ($proc -and $verified) {
                Stop-CompliTrackTree $parsedProcessId
                Write-Host "Stopped process tree rooted at PID $parsedProcessId"
            } elseif (-not $proc) {
                Write-Host "No active process found for PID $parsedProcessId"
            } else {
                Write-Warning "PID $parsedProcessId does not identify this CompliTrack checkout; leaving it running."
                $removePidFile = $false
            }
        } else {
            Write-Warning "Ignoring invalid PID in ${pidFile}: $processId"
        }
    }

    if ($removePidFile) {
        Remove-Item $pidFile -Force -ErrorAction SilentlyContinue
    }
}

function Stop-PortListener([int]$port) {
    try {
        $processIds = @(Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue |
            Select-Object -ExpandProperty OwningProcess -Unique)
    } catch {
        Write-Warning "Could not inspect listener on port $port."
        return
    }

    foreach ($processId in $processIds) {
        if ($processId -gt 0 -and
            (Get-Process -Id $processId -ErrorAction SilentlyContinue) -and
            (Test-CompliTrackProcess $processId)) {
            Stop-CompliTrackTree $processId
            Write-Host "Stopped listener process tree on port $port (PID $processId)"
        } elseif ($processId -gt 0) {
            Write-Host "Listener on port $port (PID $processId) is not verified as this checkout; leaving it running."
        }
    }
}

if (-not $KeepNgrok) {
    $tunnelDir = Join-Path $repoRoot 'storage/app/private/ngrok'
    Stop-PidFile (Join-Path $tunnelDir 'agent.pid') 'agent'
    Stop-PidFile (Join-Path $tunnelDir 'proxy.pid') 'proxy'
    Stop-PidFile (Join-Path $tunnelDir 'laravel.pid')
}

. (Join-Path $repoRoot 'scripts/push-worker.ps1')
$pushPidFile = Join-Path $repoRoot '.push-worker.pid'
if (Test-Path -LiteralPath $pushPidFile) {
    $workerId = [string](Get-Content -LiteralPath $pushPidFile -Raw)
    $worker = Get-CompliTrackPushWorker $repoRoot | Where-Object { [string]$_.ProcessId -eq $workerId.Trim() }
    if ($worker) {
        Stop-PidFile $pushPidFile
    } else {
        Remove-Item -LiteralPath $pushPidFile
    }
}

Stop-PidFile $laravelPidFile
Stop-PidFile $vitePidFile
Stop-PidFile $realtimePidFile
Stop-PidFile $schedulerPidFile

# Also stop services that were started before PID files were written or restored.
Stop-PortListener 8000
Stop-PortListener 4000
Stop-PortListener 5173

Write-Host "CompliTrack services stopped."
