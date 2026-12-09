<#
.SYNOPSIS
  Régénère les tokens NEXUS (CSS + TS pour le Web, Dart pour Flutter) depuis design-tokens/tokens.json.
#>
. "$PSScriptRoot\_common.ps1"
node "$PSScriptRoot\generate-tokens.mjs"
if ($LASTEXITCODE -ne 0) { throw 'Échec de la génération des tokens' }
Push-Location $CC.Mobile
try { dart format lib/core/theme/nexus_tokens.g.dart | Out-Null } finally { Pop-Location }
Write-Ok 'Tokens régénérés'
