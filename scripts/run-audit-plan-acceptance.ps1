param(
    [string] $RuntimeDirectory = (Join-Path $PSScriptRoot '..\storage\framework\testing\mongodb-v61')
)

$ErrorActionPreference = 'Stop'
$runtime = [System.IO.Path]::GetFullPath($RuntimeDirectory)
$connectionFile = Join-Path $runtime 'connection.json'
if (-not (Test-Path -LiteralPath $connectionFile)) {
    throw 'The isolated MongoDB connection file is unavailable. Provision the ct-v61 test server first.'
}
$config = Get-Content -Raw -LiteralPath $connectionFile | ConvertFrom-Json
$encodedUser = [System.Uri]::EscapeDataString([string] $config.username)
$encodedPassword = [System.Uri]::EscapeDataString([string] $config.password)
$uri = "mongodb://${encodedUser}:${encodedPassword}@$($config.host):$($config.port)/admin?authSource=$($config.authSource)&replicaSet=$($config.replicaSet)&serverSelectionTimeoutMS=3000"

$previous = @{}
$names = @('APP_CONFIG_CACHE', 'MONGODB_ACTIVE_ENVIRONMENT', 'MONGODB_URI', 'MONGODB_DATABASE', 'MONGODB_TEST_SERVER_ID', 'RUN_MONGODB_AUDIT_TESTS')
foreach ($name in $names) { $previous[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }
try {
    $env:APP_CONFIG_CACHE = (Join-Path $runtime 'config-cache-not-created.php')
    $env:MONGODB_ACTIVE_ENVIRONMENT = ''
    $env:MONGODB_URI = $uri
    $env:MONGODB_DATABASE = 'ct_plan_acceptance_boot'
    $env:MONGODB_TEST_SERVER_ID = 'ct-v61@127.0.0.1:27018'
    $env:RUN_MONGODB_AUDIT_TESTS = '1'
    & php (Join-Path $PSScriptRoot '..\vendor\bin\phpunit') --configuration (Join-Path $PSScriptRoot '..\phpunit.audit.xml') (Join-Path $PSScriptRoot '..\tests\Feature\AuditPlanAcceptanceMongoTest.php')
    exit $LASTEXITCODE
} finally {
    foreach ($name in $names) { [Environment]::SetEnvironmentVariable($name, $previous[$name], 'Process') }
}
