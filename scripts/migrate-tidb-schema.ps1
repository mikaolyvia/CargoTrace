$ErrorActionPreference = "Stop"

$phpExe = "C:\xampp\php\php.exe"
$artisanPath = "d:\CargoTrace\artisan"
$checkScript = "d:\CargoTrace\scripts\transfer-mysql-to-tidb.php"
$caPath = "C:\Users\Lenovo\Downloads\isrgrootx1.pem"

$targetHost = "gateway01.ap-northeast-1.prod.aws.tidbcloud.com"
$targetPort = "4000"
$targetDb   = "cargotrace_db"
$targetUser = "2VeRa1L1oDTPEgh.root"

if (-not (Test-Path $phpExe)) { Write-Error "PHP tidak ditemukan di $phpExe"; exit 1 }
if (-not (Test-Path $caPath)) { Write-Error "Sertifikat CA tidak ditemukan di $caPath"; exit 1 }
if (-not (Test-Path $checkScript)) { Write-Error "Skrip verifikasi tidak ditemukan di $checkScript"; exit 1 }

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

    # Temporary Laravel DB environment (only for this PowerShell process; .env is untouched)
    $env:DB_CONNECTION     = "mysql"
    $env:DB_HOST           = $targetHost
    $env:DB_PORT           = $targetPort
    $env:DB_DATABASE       = $targetDb
    $env:DB_USERNAME       = $targetUser
    $env:DB_PASSWORD       = $plainPass
    $env:MYSQL_ATTR_SSL_CA = $caPath
    $env:CACHE_STORE       = "array"
    $env:SESSION_DRIVER    = "array"

    # Also configure TIDB_* for transfer-mysql-to-tidb.php --check-only
    $env:TIDB_HOST         = $targetHost
    $env:TIDB_PORT         = $targetPort
    $env:TIDB_DATABASE     = $targetDb
    $env:TIDB_USERNAME     = $targetUser
    $env:TIDB_PASSWORD     = $plainPass
    $env:TIDB_SSL_CA       = $caPath

    Write-Output "=== 1. VERIFIKASI TARGET KONEKSI LARAVEL -> TIDB CLOUD ==="
    @'
<?php
require "d:/CargoTrace/vendor/autoload.php";
$app = require "d:/CargoTrace/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$connName = config('database.default');
$cfgHost  = config("database.connections.{$connName}.host");
$cfgPort  = (string) config("database.connections.{$connName}.port");
$cfgDb    = config("database.connections.{$connName}.database");

if ($connName !== 'mysql' || $cfgHost !== 'gateway01.ap-northeast-1.prod.aws.tidbcloud.com' || $cfgPort !== '4000' || $cfgDb !== 'cargotrace_db') {
    file_put_contents('php://stderr', "ABORT: Konfigurasi Laravel tidak mengarah ke TiDB Cloud (conn={$connName}, host={$cfgHost}, port={$cfgPort}, db={$cfgDb}).\n");
    exit(1);
}

$info = DB::selectOne("SELECT VERSION() AS v, DATABASE() AS db");
$ssl  = DB::selectOne("SHOW SESSION STATUS LIKE 'Ssl_cipher'");
$ver  = (string) ($info->v ?? '');
$db   = (string) ($info->db ?? '');
$ciph = (string) ($ssl->Value ?? '');

if (stripos($ver, 'TiDB') === false) {
    file_put_contents('php://stderr', "ABORT: Server terhubung bukan TiDB (VERSION={$ver}).\n");
    exit(1);
}
if ($db !== 'cargotrace_db') {
    file_put_contents('php://stderr', "ABORT: Database aktif bukan cargotrace_db (db={$db}).\n");
    exit(1);
}
if ($ciph === '') {
    file_put_contents('php://stderr', "ABORT: Koneksi tidak terenkripsi TLS (Ssl_cipher kosong).\n");
    exit(1);
}

echo "LARAVEL_TARGET_VERIFIED=OK | VERSION={$ver} | DATABASE={$db} | SSL_CIPHER={$ciph}\n";
'@ | & $phpExe
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Verifikasi target TiDB gagal. Migration tidak dijalankan."
        exit $LASTEXITCODE
    }

    Write-Output "`n=== 2. STATUS MIGRATION TIDB SEBELUM EKSEKUSI ==="
    & $phpExe $artisanPath migrate:status --no-interaction
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Gagal membaca migrate:status di TiDB."
        exit $LASTEXITCODE
    }

    Write-Output "`n=== 3. MENJALANKAN PENDING MIGRATION (php artisan migrate --force) ==="
    & $phpExe $artisanPath migrate --force --no-interaction
    if ($LASTEXITCODE -ne 0) {
        Write-Error "PROSES DIHENTIKAN: php artisan migrate --force gagal dengan exit code $LASTEXITCODE. Tidak ada DROP/TRUNCATE yang dijalankan."
        exit $LASTEXITCODE
    }

    Write-Output "`n=== 4. PEMERIKSAAN READ-ONLY PASCA MIGRATION (--check-only) ==="
    & $phpExe $checkScript --check-only
    $checkRc = $LASTEXITCODE
    Write-Output "CHECK_ONLY_EXIT=$checkRc"
    exit $checkRc
}
finally {
    if ($bstr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr) }
    $plainPass = $null
    Remove-Item Env:DB_CONNECTION, Env:DB_HOST, Env:DB_PORT, Env:DB_DATABASE, Env:DB_USERNAME, Env:DB_PASSWORD, Env:MYSQL_ATTR_SSL_CA, Env:CACHE_STORE, Env:SESSION_DRIVER -ErrorAction SilentlyContinue
    Remove-Item Env:TIDB_HOST, Env:TIDB_PORT, Env:TIDB_DATABASE, Env:TIDB_USERNAME, Env:TIDB_PASSWORD, Env:TIDB_SSL_CA -ErrorAction SilentlyContinue
}
