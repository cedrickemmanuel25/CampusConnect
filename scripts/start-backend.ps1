<#
.SYNOPSIS
  Démarre l'API Laravel (http://localhost:8000) après avoir vérifié MySQL 8.4.
.EXAMPLE
  .\scripts\start-backend.ps1
#>
[CmdletBinding()]
param([int]$Port = 8000)

. "$PSScriptRoot\_common.ps1"

& "$PSScriptRoot\mysql-start.ps1"

if (Test-PortListening $Port) { Write-Warn "Le port $Port est déjà utilisé (API déjà démarrée ?)"; return }
if (-not (Test-Path "$($CC.Backend)\vendor")) {
    Write-Step 'Installation des dépendances Composer'
    composer install --working-dir="$($CC.Backend)" --no-interaction
}
if (-not (Test-Path "$($CC.Backend)\.env")) { throw 'backend\.env absent : copier backend\.env.example puis exécuter php artisan key:generate (voir docs/setup/CONFIGURATION.md).' }

Write-Step "API Laravel sur http://localhost:$Port (Ctrl+C pour arrêter)"
Push-Location $CC.Backend
try {
    # 127.0.0.1 : accessible depuis le navigateur (localhost) et le téléphone via adb reverse.
    php artisan serve --host=127.0.0.1 --port=$Port
} finally { Pop-Location }
