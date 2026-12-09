<#
.SYNOPSIS
  Décompresse une archive du plugin NEXUS Design Exporter dans figma-export/.
.DESCRIPTION
  Sans paramètre : prend l'archive .zip la plus récente de figma-export/ et l'extrait dans
  figma-export/<nom de l'archive>/. Vérifie la présence de manifest.json et affiche ses compteurs.
.EXAMPLE
  .\scripts\figma-export-unpack.ps1
  .\scripts\figma-export-unpack.ps1 -Zip .\figma-export\campus-connect__2026-12-08-10-30.zip
#>
[CmdletBinding()]
param([string]$Zip)

. "$PSScriptRoot\_common.ps1"

$exportDir = Join-Path $CC.Root 'figma-export'
if (-not $Zip) {
    $latest = Get-ChildItem $exportDir -Filter *.zip -ErrorAction SilentlyContinue | Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if (-not $latest) { throw "Aucune archive .zip dans $exportDir : enregistrez-y l'export du plugin." }
    $Zip = $latest.FullName
}
if (-not (Test-Path $Zip)) { throw "Archive introuvable : $Zip" }

$target = Join-Path $exportDir ([IO.Path]::GetFileNameWithoutExtension($Zip))
if (Test-Path $target) { Write-Warn "Le dossier $target existe déjà : extraction ignorée (supprimez-le pour réextraire)."; return }

Write-Step "Extraction de $(Split-Path $Zip -Leaf)"
Expand-Archive -Path $Zip -DestinationPath $target
$manifest = Join-Path $target 'manifest.json'
if (-not (Test-Path $manifest)) { throw 'manifest.json absent : archive incomplète ou export annulé.' }

$m = Get-Content $manifest -Raw -Encoding UTF8 | ConvertFrom-Json
Write-Ok "Fichier Figma : $($m.file) — exporté le $($m.exportedAt)"
$m.counts.PSObject.Properties | ForEach-Object { Write-Host ("  {0,-16} {1}" -f $_.Name, $_.Value) }
if ($m.warnings.Count -gt 0) { Write-Warn "$($m.warnings.Count) avertissement(s) : voir manifest.json" }
Write-Ok "Dossier : $target"