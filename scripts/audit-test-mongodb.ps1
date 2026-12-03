param(
    [ValidateSet('Start', 'Status', 'Stop')]
    [string] $Action = 'Status',
    [string] $MongoBin = 'C:\Program Files\MongoDB\Server\8.3\bin',
    [string] $RuntimeDirectory = (Join-Path $PSScriptRoot '..\storage\framework\testing\mongodb-v61')
)

$ErrorActionPreference = 'Stop'
$runtime = [System.IO.Path]::GetFullPath($RuntimeDirectory)
$mongod = Join-Path $MongoBin 'mongod.exe'
$pidFile = Join-Path $runtime 'mongod.pid'
$keyFile = Join-Path $runtime 'replica.key'
$connectionFile = Join-Path $runtime 'connection.json'
$dataDirectory = Join-Path $runtime 'data'
$logFile = Join-Path $runtime 'mongod.log'

function Get-TestMongoProcess {
    if (-not (Test-Path -LiteralPath $pidFile)) { return $null }
    $processId = [int] (Get-Content -Raw -LiteralPath $pidFile)
    $process = Get-Process -Id $processId -ErrorAction SilentlyContinue
    if (-not $process -or [System.IO.Path]::GetFullPath($process.Path) -ne [System.IO.Path]::GetFullPath($mongod)) { return $null }
    return $process
}

switch ($Action) {
    'Start' {
        if (Get-TestMongoProcess) { Write-Output 'ct-v61 is already running on its recorded process.'; break }
        foreach ($required in @($mongod, $keyFile, $connectionFile, $dataDirectory)) {
            if (-not (Test-Path -LiteralPath $required)) { throw "Required isolated MongoDB path is unavailable: $required" }
        }
        $arguments = @(
            '--dbpath', $dataDirectory, '--port', '27018', '--bind_ip', '127.0.0.1',
            '--replSet', 'ct-v61', '--auth', '--keyFile', $keyFile,
            '--wiredTigerCacheSizeGB', '0.25', '--logpath', $logFile, '--logappend',
            '--setParameter', 'diagnosticDataCollectionEnabled=false'
        )
        $process = Start-Process -FilePath $mongod -ArgumentList $arguments -WindowStyle Hidden -PassThru
        [System.IO.File]::WriteAllText($pidFile, [string] $process.Id, [System.Text.Encoding]::ASCII)
        for ($attempt = 0; $attempt -lt 30; $attempt++) {
            Start-Sleep -Milliseconds 500
            if ($process.HasExited) { throw "ct-v61 exited during startup. Inspect $logFile" }
            $client = [System.Net.Sockets.TcpClient]::new()
            try {
                if ($client.ConnectAsync('127.0.0.1', 27018).Wait(300)) {
                    Write-Output "ct-v61 started on 127.0.0.1:27018 (process $($process.Id))."
                    break
                }
            } finally { $client.Dispose() }
        }
        if ($attempt -eq 30) { throw "ct-v61 did not accept connections. Inspect $logFile" }
    }
    'Status' {
        $process = Get-TestMongoProcess
        if ($process) { Write-Output "ct-v61 is running on its recorded process $($process.Id)." }
        else { Write-Output 'ct-v61 is stopped.' }
    }
    'Stop' {
        $process = Get-TestMongoProcess
        if (-not $process) { Write-Output 'ct-v61 is already stopped.'; break }
        Stop-Process -Id $process.Id
        $process.WaitForExit(10000) | Out-Null
        Write-Output 'ct-v61 stopped; its isolated data directory was retained.'
    }
}
