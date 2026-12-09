<#
.SYNOPSIS
  Démarre l'environnement de développement complet de CAMPUS CONNECT.
.DESCRIPTION
  1. MySQL 8.4 (port 3307, en arrière-plan)
  2. API Laravel  (http://localhost:8000) dans une nouvelle fenêtre PowerShell, puis file de travaux et outbox (2 fenêtres)
  3. Front Web    (http://localhost:5173) dans une nouvelle fenêtre PowerShell
  4. Option -Mobile : téléphone Android en USB (adb reverse) + flutter run dans une nouvelle fenêtre
  Arrêt : fermer les fenêtres, puis .\scripts\mysql-start.ps1 -Stop
.EXAMPLE
  .\scripts\start-dev.ps1
  .\scripts\start-dev.ps1 -Mobile
#>
[CmdletBinding()]
param([switch]$Mobile, [switch]$NoWeb)

. "$PSScriptRoot\_common.ps1"

function Start-Window([string]$Title, [string]$Script, [string]$ScriptArgs = '') {
    $cmd = "`$Host.UI.RawUI.WindowTitle = 'CAMPUS CONNECT - $Title'; & '$PSScriptRoot\$Script' $ScriptArgs"
    Start-Process powershell.exe -ArgumentList '-NoExit', '-ExecutionPolicy', 'Bypass', '-Command', $cmd | Out-Null
    Write-Ok "$Title : fenêtre ouverte"
}

function Wait-Http([string]$Url, [int]$Seconds = 60) {
    $sw = [Diagnostics.Stopwatch]::StartNew()
    while ($sw.Elapsed.TotalSeconds -lt $Seconds) {
        try { return (Invoke-WebRequest $Url -UseBasicParsing -TimeoutSec 3) } catch { Start-Sleep -Milliseconds 800 }
    }
    return $null
}

& "$PSScriptRoot\mysql-start.ps1"

Write-Step 'API Laravel'
if (Test-PortListening $CC.ApiPort) { Write-Warn "Port $($CC.ApiPort) déjà occupé : API supposée démarrée" } else { Start-Window 'API' 'start-backend.ps1' }
$health = Wait-Http "http://localhost:$($CC.ApiPort)/api/v1/health"
if ($health) { Write-Ok "GET /api/v1/health -> $($health.StatusCode) $($health.Content)" } else { Write-Err "L'API ne répond pas sur le port $($CC.ApiPort)" }

Write-Step 'Processus de fond (file de travaux, outbox)'
Start-Window 'Queue' 'start-workers.ps1' '-Kind queue'
Start-Window 'Outbox' 'start-workers.ps1' '-Kind outbox'

if (-not $NoWeb) {
    Write-Step 'Front Web'
    if (Test-PortListening $CC.WebPort) { Write-Warn "Port $($CC.WebPort) déjà occupé : front supposé démarré" } else { Start-Window 'Web' 'start-web.ps1' }
    if (Wait-Http "http://localhost:$($CC.WebPort)/") { Write-Ok "Front Web : http://localhost:$($CC.WebPort)" } else { Write-Err 'Vite ne répond pas' }
}

if ($Mobile) {
    Write-Step 'Mobile Flutter'
    Start-Window 'Mobile' 'start-mobile.ps1' '-Env dev'
}

Write-Host ''
Write-Ok 'Environnement lancé. Arrêt : fermer les fenêtres puis .\scripts\mysql-start.ps1 -Stop'
