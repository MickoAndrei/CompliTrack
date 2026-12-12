param(
    [switch]$DisableOpcache,
    [switch]$SkipMongoBootstrap,
    [switch]$SkipLogout,
    [switch]$SkipFrontendBuild,
    [switch]$SkipDependencyInstall,
    [switch]$DatabaseSwitchRestart,
    [switch]$RebuildFrontend,
    [switch]$DisableNgrok,
    [string]$NgrokDomain = 'undercook-ecosystem-detract.ngrok-free.dev'
)
$ErrorActionPreference = "Stop"

$repoRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $repoRoot
. (Join-Path $repoRoot 'scripts/php-development-server.ps1')

$logDir = Join-Path $repoRoot "logs"
New-Item -ItemType Directory -Force -Path $logDir | Out-Null

$appPort = 8000
$realtimePort = 4000
$npmCommand = (Get-Command npm.cmd -ErrorAction SilentlyContinue).Source
$laravelPidFile = Join-Path $repoRoot ".laravel.pid"
$vitePidFile = Join-Path $repoRoot ".vite.pid"
$realtimePidFile = Join-Path $repoRoot ".realtime.pid"
$schedulerPidFile = Join-Path $repoRoot ".scheduler.pid"

function Test-PortInUse([int]$port) {
    try {
        $listener = Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue
        return $null -ne $listener
    } catch {
        return $false
    }
}

function Stop-PidFile([string]$pidFile) {
    if (-not (Test-Path $pidFile)) { return }
    $processId = Get-Content $pidFile -ErrorAction SilentlyContinue
    if ($processId) {
        $parsedProcessId = 0
        if ([int]::TryParse([string]$processId, [ref]$parsedProcessId) -and $parsedProcessId -gt 0) {
            $proc = Get-Process -Id $parsedProcessId -ErrorAction SilentlyContinue
            $processInfo = Get-CimInstance Win32_Process -Filter "ProcessId = $parsedProcessId" -ErrorAction SilentlyContinue
            $isCompliTrack = $processInfo -and ([string]$processInfo.CommandLine).IndexOf($repoRoot, [StringComparison]::OrdinalIgnoreCase) -ge 0
            if ($proc -and $isCompliTrack) {
                & taskkill.exe /PID $parsedProcessId /T /F 2>$null | Out-Null
                if ($LASTEXITCODE -ne 0) {
                    Stop-Process -Id $parsedProcessId -Force -ErrorAction SilentlyContinue
                }
                Start-Sleep -Seconds 1
            } elseif ($proc) {
                Write-Warning "PID $parsedProcessId is not verified as this CompliTrack checkout; leaving it running."
            }
        }
    }
    Remove-Item $pidFile -Force -ErrorAction SilentlyContinue
}

function Ensure-MongoRunning {
    $envPath = Join-Path $repoRoot ".env"
    $script:MongoEnvValues = @{}
    foreach ($line in Get-Content $envPath) {
        if ($line -match '^\s*(MONGODB_URI|MONGODB_DATABASE|MONGODB_ACTIVE_ENVIRONMENT|MONGODB_LOCAL_URI|MONGODB_LOCAL_DATABASE|MONGODB_REMOTE_URI|MONGODB_REMOTE_DATABASE)\s*=\s*(.*?)\s*$') {
            $value = $Matches[2].Trim().Trim('"').Trim("'")
            $script:MongoEnvValues[$Matches[1]] = $value
        }
    }

    $activeEnvironment = $script:MongoEnvValues['MONGODB_ACTIVE_ENVIRONMENT']
    if ($activeEnvironment -in @('local', 'remote')) {
        $prefix = 'MONGODB_{0}_' -f $activeEnvironment.ToUpperInvariant()
        $script:ActiveMongoUri = $script:MongoEnvValues[$prefix + 'URI']
        $script:ActiveMongoDatabase = $script:MongoEnvValues[$prefix + 'DATABASE']
    } elseif ([string]::IsNullOrWhiteSpace($activeEnvironment)) {
        $script:ActiveMongoUri = $script:MongoEnvValues['MONGODB_URI']
        $script:ActiveMongoDatabase = $script:MongoEnvValues['MONGODB_DATABASE']
    } else {
        throw "MONGODB_ACTIVE_ENVIRONMENT must be local or remote when set."
    }

    if ([string]::IsNullOrWhiteSpace($script:ActiveMongoUri)) {
        throw "The active MongoDB URI is missing or empty in .env."
    }
    if ([string]::IsNullOrWhiteSpace($script:ActiveMongoDatabase)) {
        throw "The active MongoDB database is missing or empty in .env."
    }

    Write-Host "MongoDB target from .env: database '$($script:ActiveMongoDatabase)'."
    Write-Host "Laravel will verify connectivity against the configured MongoDB URI before startup."
}

if ($DatabaseSwitchRestart) {
    # The running installation was already checked before the switch. Reuse it.
    $SkipMongoBootstrap = $true
    $SkipLogout = $true
    $SkipFrontendBuild = $true
    $SkipDependencyInstall = $true
    foreach ($requiredPath in @('.env', 'vendor/autoload.php', 'realtime/node_modules', 'public/build/manifest.json')) {
        if (-not (Test-Path -LiteralPath (Join-Path $repoRoot $requiredPath))) {
            throw "Controlled restart requires an existing installation: $requiredPath"
        }
    }
    Get-Command php,node -ErrorAction Stop | Out-Null
    Write-Host 'Restarting existing services using built frontend assets; npm installation, build, and Vite are skipped.'
} else {
Write-Host "Checking required tools..."
$commands = @("php", "composer", "node", "npm")
foreach ($cmd in $commands) {
    $found = Get-Command $cmd -ErrorAction SilentlyContinue
    if (-not $found) { throw "$cmd is not installed or not in PATH" }
    Write-Host "  [OK] $cmd found"
}

if (-not $npmCommand) {
    throw "npm.cmd is not installed or not in PATH"
}

$phpVersion = (php -r "echo PHP_VERSION;")
if ([version]$phpVersion -lt [version]"8.2.0") {
    throw "PHP 8.2+ is required. Detected: $phpVersion"
}
Write-Host "  [OK] PHP version: $phpVersion"

$nodeVersion = (node -p "process.versions.node")
if ([version]$nodeVersion -lt [version]"20.0.0") {
    throw "Node.js 20+ is required. Detected: $nodeVersion"
}
Write-Host "  [OK] Node.js version: $nodeVersion"

Write-Host ""
Write-Host "Checking PHP extension set..."
$mods = php -m
$requiredExts = @("pdo", "pdo_sqlite", "sqlite3", "mbstring", "openssl", "tokenizer", "json", "ctype", "fileinfo", "xml", "dom", "curl")
foreach ($ext in $requiredExts) {
    if ($mods -contains $ext) {
        Write-Host "  [OK] PHP extension: $ext"
    } else {
        Write-Warning "PHP extension missing: $ext"
    }
}

if (-not (Test-Path (Join-Path $repoRoot ".env"))) {
    if (Test-Path (Join-Path $repoRoot ".env.example")) {
        Copy-Item (Join-Path $repoRoot ".env.example") (Join-Path $repoRoot ".env")
        Write-Host "  [OK] Created .env from .env.example"
    } else {
        @"
APP_NAME=CompliTrack
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000

LOG_CHANNEL=stack
LOG_LEVEL=debug

DB_CONNECTION=sqlite
DB_DATABASE=$repoRoot\database\database.sqlite
DB_FOREIGN_KEYS=true

CACHE_DRIVER=file
QUEUE_CONNECTION=sync
SESSION_DRIVER=file
SESSION_LIFETIME=120

MONGODB_URI=mongodb://127.0.0.1:27017/?directConnection=true
MONGODB_DATABASE=complitrack

BROADCAST_DRIVER=log
FILESYSTEM_DISK=local
MAIL_MAILER=log
"@ | Set-Content (Join-Path $repoRoot ".env")
        Write-Host "  [OK] Created default .env"
    }
}

$databaseDir = Join-Path $repoRoot "database"
New-Item -ItemType Directory -Force -Path $databaseDir | Out-Null
$databaseFile = Join-Path $databaseDir "database.sqlite"
if (-not (Test-Path $databaseFile)) { New-Item -ItemType File -Path $databaseFile -Force | Out-Null }

if (Test-Path (Join-Path $repoRoot "realtime")) {
    if (-not (Test-Path (Join-Path $repoRoot "realtime\.env"))) {
        if (Test-Path (Join-Path $repoRoot "realtime\.env.example")) {
            Copy-Item (Join-Path $repoRoot "realtime\.env.example") (Join-Path $repoRoot "realtime\.env")
            Write-Host "  [OK] Created realtime\.env"
        } else {
            @"
MONGODB_URI=mongodb://127.0.0.1:27017/?directConnection=true
MONGODB_DATABASE=complitrack
PORT=4000
SOCKET_CORS_ORIGIN=http://localhost:8000
"@ | Set-Content (Join-Path $repoRoot "realtime\.env")
            Write-Host "  [OK] Created default realtime\.env"
        }
    }
}

Write-Host ""
Write-Host "Installing dependencies..."
if (-not (Test-Path (Join-Path $repoRoot "vendor"))) {
    composer install --no-interaction --prefer-dist
    Write-Host "  [OK] Installed PHP dependencies"
} else {
    Write-Host "  [OK] PHP dependencies already installed"
}

# Existing node_modules may be missing dependencies added by another workspace.
if (-not $SkipDependencyInstall) {
    & $npmCommand install --no-audit --no-fund
    if ($LASTEXITCODE -ne 0) { throw "Node dependency installation failed. Resolve the npm error above before starting CompliTrack." }
    Write-Host "  [OK] Node dependencies synchronized"
}

if (Test-Path (Join-Path $repoRoot "realtime")) {
    $rtNodeModules = Join-Path $repoRoot "realtime\node_modules"
    if (-not (Test-Path $rtNodeModules)) {
        Push-Location (Join-Path $repoRoot "realtime")
        & $env:ComSpec /c "`"$npmCommand`" install"
        Pop-Location
        Write-Host "  [OK] Installed realtime dependencies"
    } else {
        Write-Host "  [OK] Realtime dependencies already installed"
    }
}

if (-not ((Get-Content (Join-Path $repoRoot ".env")) -match '^APP_KEY=') -or ((Get-Content (Join-Path $repoRoot ".env")) -match '^APP_KEY=$')) {
    php artisan key:generate --force
    Write-Host "  [OK] Generated Laravel APP_KEY"
} else {
    Write-Host "  [OK] APP_KEY already present"
}

}

Ensure-MongoRunning

Write-Host "Clearing cached Laravel configuration so the current .env MongoDB settings are used..."
php artisan config:clear
if ($LASTEXITCODE -ne 0) { throw "Could not clear Laravel configuration cache." }

Write-Host "Checking MongoDB connectivity before migrations or account logout..."
php artisan mongodb:check --ping
if ($LASTEXITCODE -ne 0) {
    throw "MongoDB connectivity check failed. Resolve the connection issue above and run start-complitrack.ps1 again. Migrations, seeding, and account logout were not attempted."
}

if ($SkipMongoBootstrap) {
    Write-Host "MongoDB migrations and seeding explicitly skipped for this controlled restart."
} else {
    Write-Host "Checking for pending migrations on the configured MongoDB database..."
    php artisan migrate --force
    if ($LASTEXITCODE -ne 0) { throw "MongoDB migrations failed. Check the active MongoDB configuration in .env." }

    # Remember seeding completion per target without storing the credential-bearing URI.
    $mongoTargetHashInput = "{0}|{1}" -f $script:ActiveMongoUri, $script:ActiveMongoDatabase
    $sha256 = [System.Security.Cryptography.SHA256]::Create()
    try {
        $mongoTargetHash = [BitConverter]::ToString($sha256.ComputeHash([Text.Encoding]::UTF8.GetBytes($mongoTargetHashInput))).Replace('-', '')
    } finally {
        $sha256.Dispose()
    }
    $bootstrapMarker = Join-Path $repoRoot "storage\app\mongo-bootstrap-$mongoTargetHash.done"

    if (Test-Path $bootstrapMarker) {
        Write-Host "MongoDB seeding already completed for this .env database target; skipping seeding."
    } else {
        Write-Host "Seeding the configured MongoDB database..."
        php artisan db:seed --force
        if ($LASTEXITCODE -ne 0) { throw "MongoDB seeding failed. Check the active MongoDB configuration in .env." }

        $markerDirectory = Split-Path -Parent $bootstrapMarker
        New-Item -ItemType Directory -Force -Path $markerDirectory | Out-Null
        Set-Content -Path $bootstrapMarker -Value "Completed $(Get-Date -Format o)"
        Write-Host "  [OK] MongoDB seeding complete for this database target."
    }
}

if (Test-PortInUse $appPort) {
    Write-Host "Laravel already running on port $appPort"
} else {
    Stop-PidFile $laravelPidFile
    if (-not $SkipLogout) {
        Write-Host "Logging out existing accounts before Laravel starts..."
        php artisan complitrack:logout-all
        if ($LASTEXITCODE -ne 0) { throw "Could not clear login sessions; Laravel was not started." }
    }
    Write-Host "Starting Laravel on port $appPort..."
    $p = Start-CompliTrackPhpServer -RepoRoot $repoRoot -Port $appPort -ServerHost '0.0.0.0' -EnableOpcache (-not $DisableOpcache)
    $p.Id | Set-Content $laravelPidFile
}

if (Test-PortInUse $realtimePort) {
    Write-Host "Realtime already running on port $realtimePort"
} else {
    Stop-PidFile $realtimePidFile
    Write-Host "Starting realtime service..."
    $realtimePath = Join-Path $repoRoot "realtime"
    if ($DatabaseSwitchRestart) {
        $nodeCommand = (Get-Command node -ErrorAction Stop).Source
        $realtimeEntry = Join-Path $realtimePath 'src/server.js'
        $p = Start-Process -FilePath $nodeCommand -ArgumentList ('"' + $realtimeEntry + '"') -WorkingDirectory $realtimePath -WindowStyle Hidden -RedirectStandardOutput "$logDir\realtime.log" -RedirectStandardError "$logDir\realtime.err.log" -PassThru
    } else {
    $npmArgs = "/d /s /c `"`"$npmCommand`" --prefix `"$realtimePath`" start`""
    $p = Start-Process -FilePath $env:ComSpec -ArgumentList $npmArgs -WorkingDirectory $realtimePath -WindowStyle Hidden -RedirectStandardOutput "$logDir\realtime.log" -RedirectStandardError "$logDir\realtime.err.log" -PassThru
    }
    $p.Id | Set-Content $realtimePidFile
}

Write-Host ""
Write-Host "Starting nightly-backup scheduler..."
$schedulerRunning = $false
if (Test-Path -LiteralPath $schedulerPidFile) {
    $schedulerProcessId = 0
    if ([int]::TryParse((Get-Content -LiteralPath $schedulerPidFile -Raw).Trim(), [ref]$schedulerProcessId)) {
        $schedulerInfo = Get-CimInstance Win32_Process -Filter "ProcessId = $schedulerProcessId" -ErrorAction SilentlyContinue
        $schedulerRunning = $schedulerInfo -and ([string]$schedulerInfo.CommandLine).Contains($repoRoot) -and ([string]$schedulerInfo.CommandLine).Contains('schedule:work')
    }
}
if (-not $schedulerRunning) {
    $schedulerArtisan = Join-Path $repoRoot "artisan"
    $schedulerProcess = Start-Process -FilePath "php" -ArgumentList "`"$schedulerArtisan`" schedule:work" -WorkingDirectory $repoRoot -WindowStyle Hidden -RedirectStandardOutput "$logDir\scheduler.log" -RedirectStandardError "$logDir\scheduler.err.log" -PassThru
    $schedulerProcess.Id | Set-Content -LiteralPath $schedulerPidFile
}

. (Join-Path $repoRoot 'scripts/push-worker.ps1')
Start-CompliTrackPushWorker -RepoRoot $repoRoot

if ($RebuildFrontend -and $SkipFrontendBuild) { throw "Choose either -RebuildFrontend or -SkipFrontendBuild." }
$frontendManifest = Join-Path $repoRoot "public\build\manifest.json"
$manifest = Get-Item -LiteralPath $frontendManifest -ErrorAction SilentlyContinue
$frontendOutdated = -not $manifest
if (-not $SkipFrontendBuild -and $manifest -and -not $RebuildFrontend) {
    # Tunnel requests use the production build even when Vite is running locally.
    $frontendInputs = @('resources\js', 'resources\css', 'resources\views', 'vite.config.js', 'package.json', 'package-lock.json')
    $frontendOutdated = $null -ne ($frontendInputs | ForEach-Object {
        $inputPath = Join-Path $repoRoot $_
        Get-Item -LiteralPath $inputPath
        if (Test-Path -LiteralPath $inputPath -PathType Container) {
            Get-ChildItem -LiteralPath $inputPath -Recurse
        }
    } | Where-Object { $_.LastWriteTimeUtc -gt $manifest.LastWriteTimeUtc } | Select-Object -First 1)
}
if (-not $SkipFrontendBuild -and ($RebuildFrontend -or $frontendOutdated)) {
    Write-Host "Building frontend..."
    $buildArgs = "/d /s /c `"`"$npmCommand`" run build > `"$logDir\frontend-build.log`" 2>&1`""
    & $env:ComSpec $buildArgs | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Frontend build failed. See logs\frontend-build.log for details." }
    Write-Host "  [OK] Frontend build complete"
}

if (-not (Test-Path -LiteralPath (Join-Path $repoRoot "public\build\manifest.json"))) {
    throw "Frontend build is missing. Run npm run build or restart without -SkipFrontendBuild."
}

$hotFile = Join-Path $repoRoot "public\hot"
if (Test-Path $hotFile) {
    Remove-Item $hotFile -Force -ErrorAction SilentlyContinue
    Write-Host "  [OK] Removed public/hot file"
}

if ($DatabaseSwitchRestart) {
    Write-Host 'Using built frontend assets; Vite is not needed for a database switch.'
} elseif (Test-PortInUse 5173) {
    Write-Host "Vite dev server already running"
} else {
    Stop-PidFile $vitePidFile
    Write-Host "Starting Vite dev server..."
    $npmArgs = "/d /s /c `"`"$npmCommand`" --prefix `"$repoRoot`" run dev`""
    $p = Start-Process -FilePath $env:ComSpec -ArgumentList $npmArgs -WorkingDirectory $repoRoot -WindowStyle Hidden -RedirectStandardOutput "$logDir\vite.log" -RedirectStandardError "$logDir\vite.err.log" -PassThru
    $p.Id | Set-Content $vitePidFile
}

if (-not $DatabaseSwitchRestart -and -not $DisableNgrok) {
    Write-Host "Starting ngrok tunnel..."
    & (Join-Path $repoRoot 'start-complitrack-ngrok.ps1') -Domain $NgrokDomain -SkipFrontendBuild -EnableOpcache:(-not $DisableOpcache) -SuppressAlreadyRunningWarning
}

Write-Host ""
Write-Host "========================================"
Write-Host "CompliTrack is running"
Write-Host "Laravel: http://localhost:$appPort"
Write-Host "Realtime: http://localhost:$realtimePort/health"
if ($DatabaseSwitchRestart) {
    Write-Host 'Frontend: existing production build'
} else {
    Write-Host "Vite: http://localhost:5173"
}
Write-Host "Logs: $logDir"
Write-Host "========================================"
