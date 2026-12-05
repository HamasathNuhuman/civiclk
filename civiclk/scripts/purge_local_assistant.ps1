param([string] $PhpExecutable = 'php')

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'load_local_database.ps1')
Set-Location (Join-Path $PSScriptRoot '..')
& $PhpExecutable scripts\purge_chat_sessions.php
if ($LASTEXITCODE -ne 0) {
    throw 'Could not purge expired assistant sessions.'
}
