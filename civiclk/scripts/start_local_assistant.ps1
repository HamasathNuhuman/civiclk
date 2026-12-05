param(
    [ValidateRange(1, 65535)]
    [int] $Port = 8000
)

$ErrorActionPreference = 'Stop'
$key = [Environment]::GetEnvironmentVariable('GEMINI_API_KEY', 'User')
if ([string]::IsNullOrWhiteSpace($key)) {
    throw 'Set GEMINI_API_KEY in your Windows user environment before starting the assistant.'
}

$env:GEMINI_API_KEY = $key
if ($env:REQUIREMENTS_STORAGE -eq 'mysql') {
    . (Join-Path $PSScriptRoot 'load_local_database.ps1')
} elseif (-not $env:REQUIREMENTS_STORAGE) {
    $env:REQUIREMENTS_STORAGE = 'snapshot'
}

Set-Location (Join-Path $PSScriptRoot '..')
$caBundle = 'C:\laragon\etc\ssl\cacert.pem'
if (Test-Path -LiteralPath $caBundle) {
    & php -d "curl.cainfo=$caBundle" -S "127.0.0.1:$Port"
} else {
    & php -S "127.0.0.1:$Port"
}
if ($LASTEXITCODE -ne 0) {
    throw 'The local PHP server could not start.'
}
