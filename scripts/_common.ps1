# Fonctions et chemins partagés par les scripts CAMPUS CONNECT (dot-sourcé, ne pas exécuter seul).
$ErrorActionPreference = 'Stop'

$CC = [ordered]@{
    Root           = (Resolve-Path "$PSScriptRoot\..").Path
    Backend        = (Join-Path (Resolve-Path "$PSScriptRoot\..").Path 'backend')
    FrontendWeb    = (Join-Path (Resolve-Path "$PSScriptRoot\..").Path 'frontend-web')
    Mobile         = (Join-Path (Resolve-Path "$PSScriptRoot\..").Path 'mobile')
    MySqlBin       = 'C:\Program Files\MySQL\MySQL Server 8.4\bin'
    MySqlBase      = Join-Path $env:LOCALAPPDATA 'CampusConnect\mysql84'
    MySqlClientCnf = Join-Path $env:LOCALAPPDATA 'CampusConnect\mysql84\client-root.cnf'
    MySqlPort      = 3307
    ApiPort        = 8000
    WebPort        = 5173
    AndroidSdk     = Join-Path $env:LOCALAPPDATA 'Android\Sdk'
    Jdk            = 'C:\Program Files\Android\Android Studio\jbr'
}

# Environnement du processus : JDK d'Android Studio et adb du SDK en priorité
# (le PATH machine contient un ancien C:\adb\platform-tools et un JDK 17 inexistant).
$env:JAVA_HOME = $CC.Jdk
$env:ANDROID_HOME = $CC.AndroidSdk
$env:ANDROID_SDK_ROOT = $CC.AndroidSdk
$env:Path = "$($CC.AndroidSdk)\platform-tools;$($CC.AndroidSdk)\cmdline-tools\latest\bin;$($CC.Jdk)\bin;" + $env:Path

function Write-Step([string]$m) { Write-Host "==> $m" -ForegroundColor Cyan }
function Write-Ok([string]$m)   { Write-Host "  [OK] $m" -ForegroundColor Green }
function Write-Warn([string]$m) { Write-Host "  [!]  $m" -ForegroundColor Yellow }
function Write-Err([string]$m)  { Write-Host "  [X]  $m" -ForegroundColor Red }

function Test-PortListening([int]$Port) {
    [bool](Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)
}
