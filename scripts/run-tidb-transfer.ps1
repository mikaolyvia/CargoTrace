param(
    [switch]$CheckOnly,
    [int]$BatchSize = 150
)

$ErrorActionPreference = "Stop"

if ($BatchSize -lt 100 -or $BatchSize -gt 200) {
    Write-Error "BatchSize harus di antara 100 dan 200."
    exit 1
}

$phpExe = "C:\xampp\php\php.exe"
$phpScript = Join-Path $PSScriptRoot "transfer-mysql-to-tidb.php"

if (-not (Test-Path $phpExe)) {
    Write-Error "PHP 8.2 tidak ditemukan di $phpExe"
    exit 1
}
if (-not (Test-Path $phpScript)) {
    Write-Error "Skrip PHP tidak ditemukan di $phpScript"
    exit 1
}

$secPass = $null
$bstr = [IntPtr]::Zero

try {
    $env:TIDB_HOST     = (Read-Host "Masukkan TIDB_HOST (mis. gateway01.xxx.prod.aws.tidbcloud.com)").Trim()
    $env:TIDB_PORT     = "4000"
    $env:TIDB_DATABASE = "cargotrace_db"
    $env:TIDB_USERNAME = (Read-Host "Masukkan TIDB_USERNAME (format <prefix>.root)").Trim()

    $secPass = Read-Host "Masukkan TIDB_PASSWORD (input tersembunyi)" -AsSecureString
    $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secPass)
    $env:TIDB_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringUni($bstr)

    $defaultCa = "C:\Users\Lenovo\Downloads\isrgrootx1.pem"
    $caInput = (Read-Host "Masukkan path sertifikat CA [Enter untuk default: $defaultCa]").Trim().Trim('"').Trim("'")
    $env:TIDB_SSL_CA = if ($caInput -ne "") { $caInput } else { $defaultCa }

    $argsList = @($phpScript, "--batch-size=$BatchSize")
    if ($CheckOnly) {
        $argsList += "--check-only"
    }

    & $phpExe @argsList
    exit $LASTEXITCODE
}
finally {
    if ($bstr -ne [IntPtr]::Zero) {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
    }
    Remove-Item Env:TIDB_HOST, Env:TIDB_PORT, Env:TIDB_DATABASE, Env:TIDB_USERNAME, Env:TIDB_PASSWORD, Env:TIDB_SSL_CA -ErrorAction SilentlyContinue
}
