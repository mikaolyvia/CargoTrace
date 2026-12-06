$ErrorActionPreference = "Continue"
$logPath = "d:\CargoTrace\storage\logs\xampp-autostart.log"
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

# 1. Start MySQL (port 3306) if not already running
$mysqlRunning = (Get-Process -Name "mysqld" -ErrorAction SilentlyContinue) -ne $null -or (Test-LocalPort -Port 3306)
if ($mysqlRunning) {
    Add-Content -Path $logPath -Value "[$timestamp] MySQL (3306) sudah aktif. Tidak perlu start ulang." -Encoding UTF8
} else {
    Start-Process -FilePath "C:\xampp\mysql\bin\mysqld.exe" `
        -ArgumentList "--defaults-file=mysql\bin\my.ini", "--standalone" `
        -WorkingDirectory "C:\xampp" `
        -WindowStyle Hidden

    $ready = $false
    for ($i = 0; $i -lt 15; $i++) {
        Start-Sleep -Seconds 1
        if (Test-LocalPort -Port 3306) {
            $ready = $true
            break
        }
    }
    $msg = if ($ready) { "MySQL (3306) berhasil dijalankan otomatis." } else { "MySQL dijalankan, masih menunggu port 3306." }
    Add-Content -Path $logPath -Value "[$timestamp] $msg" -Encoding UTF8
}

# 2. Start Apache (port 80) if not already running
$apacheRunning = (Get-Process -Name "httpd" -ErrorAction SilentlyContinue) -ne $null -or (Test-LocalPort -Port 80)
if ($apacheRunning) {
    Add-Content -Path $logPath -Value "[$timestamp] Apache (80) sudah aktif. Tidak perlu start ulang." -Encoding UTF8
} else {
    Start-Process -FilePath "C:\xampp\apache\bin\httpd.exe" `
        -WorkingDirectory "C:\xampp" `
        -WindowStyle Hidden
    Start-Sleep -Seconds 2
    $apacheReady = Test-LocalPort -Port 80
    $msg = if ($apacheReady) { "Apache (80) berhasil dijalankan otomatis." } else { "Apache dijalankan, masih menunggu port 80." }
    Add-Content -Path $logPath -Value "[$timestamp] $msg" -Encoding UTF8
}
