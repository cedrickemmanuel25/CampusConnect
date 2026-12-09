<#
.SYNOPSIS
  Démarre le front Web React/Vite (http://localhost:5173).
#>
[CmdletBinding()]
param()

. "$PSScriptRoot\_common.ps1"

if (-not (Test-Path "$($CC.FrontendWeb)\package.json")) { Write-Warn 'frontend-web non initialisé'; return }
if (Test-PortListening $CC.WebPort) { Write-Warn "Le port $($CC.WebPort) est déjà utilisé (front déjà démarré ?)"; return }
if (-not (Test-Path "$($CC.FrontendWeb)\node_modules")) {
    Write-Step 'Installation des dépendances npm'
    npm --prefix "$($CC.FrontendWeb)" ci
}
Write-Step "Front Web sur http://localhost:$($CC.WebPort) (Ctrl+C pour arrêter)"
Push-Location $CC.FrontendWeb
try { npm run dev } finally { Pop-Location }
