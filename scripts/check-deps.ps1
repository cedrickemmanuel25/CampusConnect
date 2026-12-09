<#
.SYNOPSIS
  Vérifie (et installe avec -Install) les dépendances des trois applications : Composer, npm, pub.
#>
[CmdletBinding()]
param([switch]$Install)

. "$PSScriptRoot\_common.ps1"
$ErrorActionPreference = 'Continue'
$fail = 0

Write-Step 'Backend Laravel (Composer)'
Push-Location $CC.Backend
try {
    if (-not (Test-Path vendor) -and $Install) { composer install --no-interaction }
    if (Test-Path vendor) {
        composer validate --no-check-publish --no-ansi 2>&1 | Select-Object -First 1 | ForEach-Object { Write-Ok $_ }
        Write-Ok ((php artisan --version --no-ansi) -join '')
        $sanctum = composer show laravel/sanctum --no-ansi 2>$null | Select-String '^versions' | Select-Object -First 1
        if ($sanctum) { Write-Ok "laravel/sanctum $($sanctum.Line -replace '^versions\s*:\s*\*?\s*', '')" } else { Write-Err 'laravel/sanctum absent'; $fail++ }
    } else { Write-Err 'vendor/ absent : relancer avec -Install'; $fail++ }
    if (-not (Test-Path .env)) { Write-Err '.env absent (voir docs/setup/CONFIGURATION.md)'; $fail++ }
} finally { Pop-Location }

Write-Step 'Front Web (npm)'
Push-Location $CC.FrontendWeb
try {
    if (-not (Test-Path node_modules) -and $Install) { npm ci }
    if (Test-Path node_modules) {
        $ls = npm ls --depth=0 2>&1
        if ($LASTEXITCODE -eq 0) { Write-Ok "$(@($ls).Count - 2) dépendances directes cohérentes avec package-lock.json" }
        else { Write-Err 'npm ls signale des incohérences :'; $ls | Select-String 'ERR|invalid|missing' | ForEach-Object { Write-Host "       $_" }; $fail++ }
    } else { Write-Err 'node_modules/ absent : relancer avec -Install'; $fail++ }
} finally { Pop-Location }

Write-Step 'Mobile Flutter (pub)'
Push-Location $CC.Mobile
try {
    if ($Install) { flutter pub get | Out-Null }
    if (Test-Path .dart_tool\package_config.json) { Write-Ok 'package_config.json présent (pub get effectué)' }
    else { Write-Err 'pub get jamais exécuté : relancer avec -Install'; $fail++ }
    $outdated = flutter pub outdated --no-dev-dependencies --show-all 2>$null | Select-String 'upgradable'
    if ($outdated) { Write-Warn 'Des mises à jour de paquets sont disponibles (flutter pub outdated)' }
} finally { Pop-Location }

Write-Step 'Tokens NEXUS générés'
foreach ($f in "$($CC.FrontendWeb)\src\styles\tokens.css", "$($CC.FrontendWeb)\src\styles\tokens.ts", "$($CC.Mobile)\lib\core\theme\nexus_tokens.g.dart") {
    if (-not (Test-Path $f)) { Write-Err "$f absent : .\scripts\generate-tokens.ps1"; $fail++ }
    elseif ((Get-Item $f).LastWriteTime -lt (Get-Item "$($CC.Root)\design-tokens\tokens.json").LastWriteTime) { Write-Warn "$(Split-Path $f -Leaf) plus ancien que tokens.json : régénérer" }
    else { Write-Ok (Split-Path $f -Leaf) }
}

if ($fail) { Write-Err "$fail problème(s)"; exit 1 }
Write-Ok 'Dépendances OK'
