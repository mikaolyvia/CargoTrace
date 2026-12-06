$ErrorActionPreference = "Continue"
$logPath = "d:\CargoTrace\storage\logs\webserver.log"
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

# 1. Prevent duplicate server on port 8000
if (Test-LocalPort -Port 8000) {
    Add-Content -Path $logPath -Value "[$timestamp] Web server CargoTrace (127.0.0.1:8000) sudah aktif. Tidak perlu start ulang." -Encoding UTF8
    exit 0
}

# 2. Wait up to 20s for MySQL (3306) after Windows logon
$mysqlReady = Test-LocalPort -Port 3306
if (-not $mysqlReady) {
    for ($i = 0; $i -lt 20; $i++) {
        Start-Sleep -Seconds 1
        if (Test-LocalPort -Port 3306) {
            $mysqlReady = $true
            break
        }
    }
}

# 3. Start Laravel HTTP server in background (hidden window)
$proc = Start-Process -FilePath "C:\xampp\php\php.exe" `
    -ArgumentList "d:\CargoTrace\artisan", "serve", "--host=127.0.0.1", "--port=8000" `
    -WorkingDirectory "d:\CargoTrace" `
    -WindowStyle Hidden `
    -PassThru

$webReady = $false
for ($i = 0; $i -lt 10; $i++) {
    Start-Sleep -Seconds 1
    if (Test-LocalPort -Port 8000) {
        $webReady = $true
        break
    }
}

if ($webReady) {
    Add-Content -Path $logPath -Value "[$timestamp] CargoTrace Web Server berhasil dijalankan di http://127.0.0.1:8000 (PID: $($proc.Id), MySQL ready: $mysqlReady)." -Encoding UTF8
} else {
    Add-Content -Path $logPath -Value "[$timestamp] WARN: CargoTrace Web Server dimulai (PID: $($proc.Id)), tetapi port 8000 belum merespons dalam 10 detik." -Encoding UTF8
}
