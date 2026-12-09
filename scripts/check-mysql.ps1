<#
.SYNOPSIS
  Vérifie l'instance MySQL 8.4 de CAMPUS CONNECT : port, version, bases, connexion de l'utilisateur applicatif.
#>
[CmdletBinding()]
param()

. "$PSScriptRoot\_common.ps1"
$ok = $true

Write-Step "MySQL 8.4 (127.0.0.1:$($CC.MySqlPort))"
if (-not (Test-PortListening $CC.MySqlPort)) { Write-Err "Aucun serveur sur le port $($CC.MySqlPort). Lancer : .\scripts\mysql-start.ps1"; exit 1 }
Write-Ok "Port $($CC.MySqlPort) en écoute"

$appCnf = Join-Path $CC.MySqlBase 'client-app.cnf'
$out = & "$($CC.MySqlBin)\mysql.exe" --defaults-extra-file="$appCnf" --batch --skip-column-names -e "SELECT VERSION(); SELECT @@character_set_server; SHOW DATABASES LIKE 'campus_connect%';" 2>&1
if ($LASTEXITCODE -ne 0) { Write-Err "Connexion de l'utilisateur campus_connect impossible : $out"; exit 1 }
$lines = @($out | Where-Object { $_ -notmatch 'Warning' })
Write-Ok "Version : $($lines[0]) ; jeu de caractères : $($lines[1])"
foreach ($db in 'campus_connect_dev', 'campus_connect_test') {
    if ($lines -contains $db) { Write-Ok "Base $db présente" } else { Write-Err "Base $db absente"; $ok = $false }
}

Push-Location $CC.Backend
try {
    $status = php artisan migrate:status --no-ansi 2>&1
    if ($LASTEXITCODE -eq 0) { Write-Ok "Laravel connecté ; migrations : $(@($status | Select-String 'Ran').Count) exécutée(s), $(@($status | Select-String 'Pending').Count) en attente" }
    else { Write-Err "Laravel ne joint pas la base : $($status | Select-Object -Last 3)"; $ok = $false }
} finally { Pop-Location }

if (Test-PortListening 3306) { Write-Warn 'Le port 3306 est occupé par MariaDB/XAMPP (autres projets) : non utilisé par CAMPUS CONNECT.' }
if (-not $ok) { exit 1 }
