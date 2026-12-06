$ErrorActionPreference = "Stop"

$phpExe      = "C:\xampp\php\php.exe"
$repairPhp   = Join-Path $PSScriptRoot "repair-tidb-notifications.php"
$checkPhp    = Join-Path $PSScriptRoot "transfer-mysql-to-tidb.php"
$artisanPath = "d:\CargoTrace\artisan"
$caPath      = "C:\Users\Lenovo\Downloads\isrgrootx1.pem"

$targetHost = "gateway01.ap-northeast-1.prod.aws.tidbcloud.com"
$targetPort = "4000"
$targetDb   = "cargotrace_db"
$targetUser = "2VeRa1L1oDTPEgh.root"

if (-not (Test-Path $phpExe)) { Write-Error "PHP tidak ditemukan di $phpExe"; exit 1 }
if (-not (Test-Path $repairPhp)) { Write-Error "Skrip repair PHP tidak ditemukan di $repairPhp"; exit 1 }
if (-not (Test-Path $checkPhp)) { Write-Error "Skrip check PHP tidak ditemukan di $checkPhp"; exit 1 }
if (-not (Test-Path $caPath)) { Write-Error "Sertifikat CA tidak ditemukan di $caPath"; exit 1 }

$secPass = $null
$bstr = [IntPtr]::Zero

try {
    $secPass = Read-Host "Masukkan password TiDB untuk $targetUser (tersembunyi)" -AsSecureString
    $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secPass)
    $plainPass = [Runtime.InteropServices.Marshal]::PtrToStringUni($bstr)

    if ([string]::IsNullOrEmpty($plainPass)) {
        Write-Error "Password kosong. Proses dibatalkan."
        exit 1
    }

    $env:DB_CONNECTION     = "mysql"
    $env:DB_HOST           = $targetHost
    $env:DB_PORT           = $targetPort
    $env:DB_DATABASE       = $targetDb
    $env:DB_USERNAME       = $targetUser
    $env:DB_PASSWORD       = $plainPass
    $env:MYSQL_ATTR_SSL_CA = $caPath
    $env:CACHE_STORE       = "array"
    $env:SESSION_DRIVER    = "array"

    $env:TIDB_HOST         = $targetHost
    $env:TIDB_PORT         = $targetPort
    $env:TIDB_DATABASE     = $targetDb
    $env:TIDB_USERNAME     = $targetUser
    $env:TIDB_PASSWORD     = $plainPass
    $env:TIDB_SSL_CA       = $caPath

    Write-Output "=== 1. PERBAIKI TABEL notifications NON-DESTRUKTIF & CATAT MIGRATION #12 ==="
    & $phpExe $repairPhp
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Perbaikan tabel notifications gagal. Proses dihentikan."
        exit $LASTEXITCODE
    }

    Write-Output "`n=== 2. JALANKAN SISA PENDING MIGRATION (#13 s.d. #21) ==="
    & $phpExe $artisanPath migrate --force --no-interaction
    if ($LASTEXITCODE -ne 0) {
        Write-Error "PROSES DIHENTIKAN: php artisan migrate --force gagal dengan exit code $LASTEXITCODE."
        exit $LASTEXITCODE
    }

    Write-Output "`n=== 3. VERIFIKASI READ-ONLY PRE-FLIGHT (--check-only) ==="
    & $phpExe $checkPhp --check-only
    $rc = $LASTEXITCODE
    Write-Output "CHECK_ONLY_EXIT=$rc"
    exit $rc
}
finally {
    if ($bstr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr) }
    $plainPass = $null
    Remove-Item Env:DB_CONNECTION, Env:DB_HOST, Env:DB_PORT, Env:DB_DATABASE, Env:DB_USERNAME, Env:DB_PASSWORD, Env:MYSQL_ATTR_SSL_CA, Env:CACHE_STORE, Env:SESSION_DRIVER -ErrorAction SilentlyContinue
    Remove-Item Env:TIDB_HOST, Env:TIDB_PORT, Env:TIDB_DATABASE, Env:TIDB_USERNAME, Env:TIDB_PASSWORD, Env:TIDB_SSL_CA -ErrorAction SilentlyContinue
}
