# Reset the local PostgreSQL "postgres" user's password (Windows, PostgreSQL 18).
# Run ONCE in PowerShell opened with "Run as Administrator":
#   powershell -ExecutionPolicy Bypass -File C:\projects\invoice-delivery-system\scripts\reset-postgres-password.ps1
#
# What it does:
#   1. Backs up pg_hba.conf, switches local connections to "trust" for a moment.
#   2. Restarts PostgreSQL, sets the password you type, restores pg_hba.conf, restarts again.
#   3. Writes DB_PASSWORD into backend\.env and creates the app + test databases.

$ErrorActionPreference = 'Stop'
$pgRoot  = 'C:\Program Files\PostgreSQL\18'
$hba     = Join-Path $pgRoot 'data\pg_hba.conf'
$psql    = Join-Path $pgRoot 'bin\psql.exe'
$service = 'postgresql-x64-18'
$envFile = Join-Path $PSScriptRoot '..\backend\.env'

$isAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $isAdmin) { Write-Host 'Please run this script in PowerShell opened as Administrator.' -ForegroundColor Red; exit 1 }

$secure  = Read-Host 'New password for postgres user' -AsSecureString
$confirm = Read-Host 'Type it again' -AsSecureString
$plain   = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure))
$plain2  = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($confirm))
if ($plain -ne $plain2 -or $plain.Length -lt 6) { Write-Host 'Passwords differ or shorter than 6 characters.' -ForegroundColor Red; exit 1 }
if ($plain -match "['`"\\$ ]") { Write-Host 'Please use letters, digits and symbols other than quote, backslash, dollar and space.' -ForegroundColor Red; exit 1 }

$backup = "$hba.bak-idms"
Copy-Item $hba $backup -Force
try {
    (Get-Content $hba) -replace 'scram-sha-256|md5', 'trust' | Set-Content $hba -Encoding ascii
    Restart-Service $service
    Start-Sleep -Seconds 3
    & $psql -h 127.0.0.1 -U postgres -w -c "ALTER USER postgres WITH PASSWORD '$plain';" | Out-Null
    foreach ($db in 'invoice_management_system', 'invoice_management_system_test') {
        $exists = & $psql -h 127.0.0.1 -U postgres -w -tAc "SELECT 1 FROM pg_database WHERE datname='$db'"
        if (-not $exists) { & $psql -h 127.0.0.1 -U postgres -w -c "CREATE DATABASE $db ENCODING 'UTF8' TEMPLATE template0;" | Out-Null; Write-Host "Created database $db" }
    }
}
finally {
    Copy-Item $backup $hba -Force
    Restart-Service $service
}

if (Test-Path $envFile) {
    $content = [IO.File]::ReadAllText($envFile)
    $content = [regex]::Replace($content, '(?m)^DB_PASSWORD=.*$', "DB_PASSWORD=`"$plain`"")
    [IO.File]::WriteAllText($envFile, $content)
    Write-Host 'backend\.env updated.'
}
Write-Host 'Done. Password reset and security settings restored.' -ForegroundColor Green
