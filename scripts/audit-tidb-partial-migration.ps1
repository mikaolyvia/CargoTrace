$ErrorActionPreference = "Stop"

$phpExe = "C:\xampp\php\php.exe"
$phpScript = Join-Path $PSScriptRoot "audit-tidb-partial-migration.php"
$caPath = "C:\Users\Lenovo\Downloads\isrgrootx1.pem"

$targetHost = "gateway01.ap-northeast-1.prod.aws.tidbcloud.com"
$targetPort = "4000"
$targetDb   = "cargotrace_db"
$targetUser = "2VeRa1L1oDTPEgh.root"

if (-not (Test-Path $phpExe)) { Write-Error "PHP tidak ditemukan di $phpExe"; exit 1 }
if (-not (Test-Path $phpScript)) { Write-Error "Skrip PHP tidak ditemukan di $phpScript"; exit 1 }
if (-not (Test-Path $caPath)) { Write-Error "Sertifikat CA tidak ditemukan di $caPath"; exit 1 }

$secPass = $null
$bstr = [IntPtr]::Zero

try {
    $secPass = Read-Host "Masukkan password TiDB untuk $targetUser (tersembunyi, hanya untuk audit READ-ONLY)" -AsSecureString
    $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secPass)
    $plainPass = [Runtime.InteropServices.Marshal]::PtrToStringUni($bstr)

    if ([string]::IsNullOrEmpty($plainPass)) {
        Write-Error "Password kosong. Audit dibatalkan."
        exit 1
    }

    $env:TIDB_HOST     = $targetHost
    $env:TIDB_PORT     = $targetPort
    $env:TIDB_DATABASE = $targetDb
    $env:TIDB_USERNAME = $targetUser
    $env:TIDB_PASSWORD = $plainPass
    $env:TIDB_SSL_CA   = $caPath

    & $phpExe $phpScript
    exit $LASTEXITCODE
}
finally {
    if ($bstr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr) }
    $plainPass = $null
    Remove-Item Env:TIDB_HOST, Env:TIDB_PORT, Env:TIDB_DATABASE, Env:TIDB_USERNAME, Env:TIDB_PASSWORD, Env:TIDB_SSL_CA -ErrorAction SilentlyContinue
}
