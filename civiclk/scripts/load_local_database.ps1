Add-Type -AssemblyName System.Security
$credentialPath = Join-Path $env:LOCALAPPDATA 'CivicLK\db-password.dat'
if (-not (Test-Path -LiteralPath $credentialPath)) {
    throw 'The local CivicLK database credential is missing.'
}
$encrypted = [System.IO.File]::ReadAllBytes($credentialPath)
$clear = [System.Security.Cryptography.ProtectedData]::Unprotect(
    $encrypted, $null, [System.Security.Cryptography.DataProtectionScope]::CurrentUser
)
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_NAME = 'civiclk'
$env:DB_USER = 'civiclk_app'
$env:DB_PASSWORD = [Text.Encoding]::UTF8.GetString($clear)
