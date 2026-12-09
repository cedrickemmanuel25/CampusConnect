<#
.SYNOPSIS
  Démarre l'instance MySQL 8.4 dédiée à CAMPUS CONNECT (port 3307, 127.0.0.1).
.DESCRIPTION
  L'instance tourne en processus utilisateur (aucun service Windows, aucun droit administrateur).
  Elle est indépendante de MariaDB/XAMPP (port 3306), qui n'est pas modifié.
  Données : %LOCALAPPDATA%\CampusConnect\mysql84
#>
[CmdletBinding()]
param([switch]$Stop)

. "$PSScriptRoot\_common.ps1"

if ($Stop) {
    if (Test-PortListening $CC.MySqlPort) {
        Write-Step "Arrêt de MySQL 8.4 (port $($CC.MySqlPort))"
        & "$($CC.MySqlBin)\mysqladmin.exe" --defaults-extra-file="$($CC.MySqlClientCnf)" shutdown
        Write-Ok "Arrêt demandé"
    } else { Write-Warn "MySQL n'est pas démarré sur le port $($CC.MySqlPort)" }
    return
}

if (Test-PortListening $CC.MySqlPort) { Write-Ok "MySQL 8.4 déjà actif sur 127.0.0.1:$($CC.MySqlPort)"; return }
if (-not (Test-Path "$($CC.MySqlBase)\my.ini")) { throw "Instance absente : $($CC.MySqlBase)\my.ini. Voir docs/setup/INSTALLATION.md (§ MySQL)." }

Write-Step "Démarrage de MySQL 8.4 sur 127.0.0.1:$($CC.MySqlPort)"
Start-Process -FilePath "$($CC.MySqlBin)\mysqld.exe" -ArgumentList "--defaults-file=`"$($CC.MySqlBase)\my.ini`"" -WindowStyle Hidden
for ($i = 0; $i -lt 30; $i++) { if (Test-PortListening $CC.MySqlPort) { break }; Start-Sleep -Seconds 1 }
if (Test-PortListening $CC.MySqlPort) { Write-Ok "MySQL 8.4 prêt" } else { throw "MySQL n'a pas démarré. Journal : $($CC.MySqlBase)\logs\mysqld.err" }
