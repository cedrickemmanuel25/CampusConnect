<#
.SYNOPSIS
  Démarre un processus de fond de l'API : file de travaux Laravel ou diffusion de l'outbox.
.DESCRIPTION
  -Kind queue  : php artisan queue:work (imports, calcul de jury… — QUEUE_CONNECTION=database)
  -Kind outbox : php artisan campus:outbox --loop (notifications internes, F-NTF-01)
  Ctrl+C pour arrêter.
.EXAMPLE
  .\scripts\start-workers.ps1 -Kind queue
  .\scripts\start-workers.ps1 -Kind outbox
#>
[CmdletBinding()]
param([Parameter(Mandatory)][ValidateSet('queue', 'outbox')][string]$Kind)

. "$PSScriptRoot\_common.ps1"

if (-not (Test-Path "$($CC.Backend)\.env")) { throw 'backend\.env absent (voir docs/setup/CONFIGURATION.md).' }

Push-Location $CC.Backend
try {
    if ($Kind -eq 'queue') {
        Write-Step 'File de travaux Laravel (Ctrl+C pour arrêter)'
        php artisan queue:work --tries=3 --backoff=10 --sleep=2
    } else {
        Write-Step 'Diffusion de l''outbox (Ctrl+C pour arrêter)'
        php artisan campus:outbox --loop --sleep=2
    }
} finally { Pop-Location }