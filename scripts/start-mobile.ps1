<#
.SYNOPSIS
  Lance l'application Flutter sur le téléphone Android branché en USB.
.DESCRIPTION
  Prérequis téléphone : Options pour les développeurs + Débogage USB activés, autorisation
  « Autoriser le débogage USB » acceptée sur l'écran du téléphone.
  Le script crée un tunnel « adb reverse tcp:8000 tcp:8000 » : sur le téléphone, http://127.0.0.1:8000
  atteint l'API Laravel du PC (pas de Wi-Fi, pas de pare-feu, pas d'adresse IP à configurer).
.PARAMETER Env
  dev (défaut), test ou prod : fichier mobile/env/<Env>.json passé via --dart-define-from-file.
.PARAMETER Device
  Numéro de série adb du téléphone (défaut : premier appareil physique connecté).
#>
[CmdletBinding()]
param([ValidateSet('dev', 'test', 'prod')][string]$Env = 'dev', [string]$Device)

. "$PSScriptRoot\_common.ps1"

if (-not $Device) {
    $lines = @(& adb devices | Select-Object -Skip 1 | Where-Object { $_ -match '\S' })
    $unauth = $lines | Where-Object { $_ -match '\sunauthorized$' }
    if ($unauth) { throw "Téléphone non autorisé ($($unauth -join ', ')) : accepter « Autoriser le débogage USB » sur l'écran du téléphone puis relancer." }
    $Device = ($lines | Where-Object { $_ -match '\sdevice$' } | Select-Object -First 1) -replace '\s+device$', ''
    if (-not $Device) { throw 'Aucun téléphone détecté. Brancher le câble USB (mode transfert de fichiers), activer le débogage USB, puis relancer. Vérifier avec : adb devices' }
}
$model = (& adb -s $Device shell getprop ro.product.model) -join ''
$android = (& adb -s $Device shell getprop ro.build.version.release) -join ''
Write-Ok "Téléphone : $model (Android $android, $Device)"

if ($Env -ne 'prod') {
    & adb -s $Device reverse "tcp:$($CC.ApiPort)" "tcp:$($CC.ApiPort)" | Out-Null
    Write-Ok "Tunnel adb reverse : téléphone 127.0.0.1:$($CC.ApiPort) -> PC 127.0.0.1:$($CC.ApiPort)"
    if (-not (Test-PortListening $CC.ApiPort)) { Write-Warn "L'API n'écoute pas sur $($CC.ApiPort) : lancer .\scripts\start-backend.ps1" }
    # Liens « Accéder à la plateforme Web » / « Besoin d'aide ? » de l'application (WEB_BASE_URL = http://localhost:5173).
    & adb -s $Device reverse "tcp:$($CC.WebPort)" "tcp:$($CC.WebPort)" | Out-Null
    Write-Ok "Tunnel adb reverse : téléphone localhost:$($CC.WebPort) -> PC localhost:$($CC.WebPort) (front Web)"
}

Push-Location $CC.Mobile
try {
    flutter pub get
    Write-Step "flutter run ($Env) sur $model — r : hot reload, R : hot restart, q : quitter"
    flutter run -d $Device --dart-define-from-file="env/$Env.json"
} finally { Pop-Location }
