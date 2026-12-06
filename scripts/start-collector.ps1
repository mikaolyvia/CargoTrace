$ErrorActionPreference = "Continue"
$logPath = "d:\CargoTrace\storage\logs\ais-collector.log"
$errPath = "d:\CargoTrace\storage\logs\ais-collector-err.log"
$pidPath = "d:\CargoTrace\storage\logs\ais-collector.pid"
$pyExe = "C:\Users\Lenovo\AppData\Local\Programs\Python\Python312\python.exe"
$scriptPath = "d:\CargoTrace\python\ais_collector.py"
$timestamp = (Get-Date).ToUniversalTime().ToString("yyyy-MM-dd HH:mm:ss 'UTC'")

function Test-LocalPort {
    param([int]$Port)
    try {
        $tcp = New-Object System.Net.Sockets.TcpClient
        $iar = $tcp.BeginConnect("127.0.0.1", $Port, $null, $null)
        $connected = $iar.AsyncWaitHandle.WaitOne(1000, $false)
        if ($connected -and $tcp.Connected) {
            $tcp.EndConnect($iar)
            $tcp.Close()
            return $true
        }
        $tcp.Close()
    } catch {}
    return $false
}

# 1. Prevent duplicate collector instances using PID tracking
if (Test-Path $pidPath) {
    $existingPid = (Get-Content $pidPath -Raw).Trim()
    if ($existingPid -match '^\d+$') {
        $existingProc = Get-Process -Id ([int]$existingPid) -ErrorAction SilentlyContinue
        if ($existingProc -and $existingProc.ProcessName -match 'python') {
            Add-Content -Path $logPath -Value "[$timestamp] [AIS-Collector-Starter] Collector sudah aktif (PID: $existingPid). Tidak perlu start ulang." -Encoding UTF8
            exit 0
        }
    }
}

# 2. Wait up to 30s for MySQL (3306) and Laravel HTTP Server (8000) after Windows logon
for ($i = 0; $i -lt 30; $i++) {
    if ((Test-LocalPort -Port 3306) -and (Test-LocalPort -Port 8000)) {
        break
    }
    Start-Sleep -Seconds 1
}

if (-not (Test-LocalPort -Port 8000)) {
    Add-Content -Path $logPath -Value "[$timestamp] [AIS-Collector-Starter] SKIP: Web server CargoTrace (127.0.0.1:8000) belum siap." -Encoding UTF8
    exit 0
}

# 3. Rotate log if > 2 MB
if ((Test-Path $logPath) -and ((Get-Item $logPath).Length -gt 2097152)) {
    $tail = Get-Content -Path $logPath -Tail 500
    Set-Content -Path $logPath -Value $tail -Encoding UTF8
}

$proc = Start-Process -FilePath $pyExe `
    -ArgumentList "-u", $scriptPath, "--mode", "auto", "--url", "http://127.0.0.1:8000" `
    -WorkingDirectory "d:\CargoTrace" `
    -RedirectStandardOutput $logPath `
    -RedirectStandardError $errPath `
    -WindowStyle Hidden `
    -PassThru

Set-Content -Path $pidPath -Value $proc.Id -Encoding ASCII
