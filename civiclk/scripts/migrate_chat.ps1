$base='C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin'
$password = Get-Content (Join-Path $env:LOCALAPPDATA 'CivicLK\db-password.dat')
& "$base\mysql.exe" -u civiclk -p"$password" -h 127.0.0.1 -P 3306 civiclk -e "ALTER TABLE chat_sessions ADD COLUMN conversation_history LONGTEXT NOT NULL AFTER document_answers;"
if ($LASTEXITCODE -eq 0) {
    Write-Output "Migration successful: conversation_history column added."
} else {
    Write-Output "Migration failed or column already exists."
}
