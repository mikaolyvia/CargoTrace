param(
    [string]$DbHostOverride = "",
    [int]$DbPortOverride = 0
)

$ErrorActionPreference = "Continue"
Set-Location "d:\CargoTrace"

$logPath = "d:\CargoTrace\storage\logs\scheduler.log"
$phpExe = "C:\xampp\php\php.exe"
$artisanPath = "d:\CargoTrace\artisan"
$timestamp = (Get-Date).ToUniversalTime().ToString("yyyy-MM-dd HH:mm:ss 'UTC'")

# Keep scheduler.log bounded (< 2 MB)
if (Test-Path $logPath) {
    $size = (Get-Item $logPath).Length
    if ($size -gt 2097152) {
        $tail = Get-Content -Path $logPath -Tail 500
        Set-Content -Path $logPath -Value $tail -Encoding UTF8
    }
}

# Read DB_HOST / DB_PORT from .env without logging any credentials
$dbHost = "127.0.0.1"
$dbPort = 3306
if (Test-Path "d:\CargoTrace\.env") {
    foreach ($line in Get-Content "d:\CargoTrace\.env") {
        if ($line -match '^\s*DB_HOST\s*=\s*(.+?)\s*$') {
            $dbHost = $Matches[1].Trim('"').Trim("'")
        } elseif ($line -match '^\s*DB_PORT\s*=\s*(\d+)\s*$') {
            $dbPort = [int]$Matches[1]
        }
    }
}

if ($DbHostOverride -ne "") { $dbHost = $DbHostOverride }
if ($DbPortOverride -gt 0) { $dbPort = $DbPortOverride }

# 1. Fast TCP port readiness check for MySQL before invoking Laravel Scheduler
$mysqlTcpReady = $false
try {
    $tcp = New-Object System.Net.Sockets.TcpClient
    $iar = $tcp.BeginConnect($dbHost, $dbPort, $null, $null)
    $connected = $iar.AsyncWaitHandle.WaitOne(1500, $false)
    if ($connected -and $tcp.Connected) {
        $tcp.EndConnect($iar)
        $mysqlTcpReady = $true
    }
    $tcp.Close()
} catch {
    $mysqlTcpReady = $false
}

if (-not $mysqlTcpReady) {
    Add-Content -Path $logPath -Value "[$timestamp]`r`nSKIP: MySQL (${dbHost}:${dbPort}) belum aktif/siap. Laravel schedule:run ditunda.`r`n" -Encoding UTF8
    exit 0
}

# 2. Verify Laravel DB connection & schema readiness (works on XAMPP MariaDB/MySQL without performance_schema)
if ($DbPortOverride -eq 0 -and $DbHostOverride -eq "") {
    $dbCheck = & $phpExe $artisanPath migrate:status --no-interaction 2>&1 | Out-String
    if ($LASTEXITCODE -ne 0) {
        Add-Content -Path $logPath -Value "[$timestamp]`r`nSKIP: Koneksi database Laravel belum siap. Laravel schedule:run ditunda.`r`n" -Encoding UTF8
        exit 0
    }
}

# 3. Run Laravel Scheduler safely
$output = & $phpExe $artisanPath schedule:run --no-interaction 2>&1 | Out-String
$trimmed = $output.Trim()
if ($trimmed -eq "") {
    $trimmed = "INFO  No scheduled commands are ready to run."
}
Add-Content -Path $logPath -Value "[$timestamp]`r`n$trimmed`r`n" -Encoding UTF8
