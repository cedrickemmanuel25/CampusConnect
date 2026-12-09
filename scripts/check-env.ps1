<#
.SYNOPSIS
  Vérifie les outils de la machine (versions, variables d'environnement, ports) pour CAMPUS CONNECT.
.DESCRIPTION
  Lecture seule : n'installe et ne modifie rien. Code de sortie 1 si un outil obligatoire manque.
#>
[CmdletBinding()]
param()

. "$PSScriptRoot\_common.ps1"
$ErrorActionPreference = 'Continue'
$missing = 0

function Test-Tool([string]$Label, [scriptblock]$Probe, [switch]$Optional) {
    try {
        $global:LASTEXITCODE = 0
        $all = @(& $Probe 2>&1)
        if ($LASTEXITCODE -ne 0) { throw "code $LASTEXITCODE" }
        $v = $all | ForEach-Object { "$_" } | Where-Object { $_.Trim() } | Select-Object -First 1
        if (-not $v) { throw 'aucune sortie' }
        Write-Ok ("{0,-16} {1}" -f $Label, "$v".Trim())
    } catch {
        if ($Optional) { Write-Warn ("{0,-16} absent ({1})" -f $Label, $_) }
        else { Write-Err ("{0,-16} absent ({1})" -f $Label, $_); $script:missing++ }
    }
}

Write-Step 'Outils'
Test-Tool 'Git'        { git --version }
Test-Tool 'PHP'        { php -r 'echo PHP_VERSION;' }
Test-Tool 'Composer'   { composer --version --no-ansi }
Test-Tool 'Node.js'    { node --version }
Test-Tool 'npm'        { npm --version }
Test-Tool 'TypeScript' { & "$($CC.FrontendWeb)\node_modules\.bin\tsc.cmd" --version } -Optional
Test-Tool 'MySQL 8.4'  { & "$($CC.MySqlBin)\mysqld.exe" --version }
Test-Tool 'Java (JBR)' { & "$($CC.Jdk)\bin\java.exe" -version }
Test-Tool 'Flutter'    { flutter --version --suppress-analytics }
Test-Tool 'Dart'       { dart --version }
Test-Tool 'adb (SDK)'  { & "$($CC.AndroidSdk)\platform-tools\adb.exe" version }
Test-Tool 'sdkmanager' { & "$($CC.AndroidSdk)\cmdline-tools\latest\bin\sdkmanager.bat" --version }
Test-Tool 'VS Code'    { code --version } -Optional

Write-Step 'Extensions PHP requises par Laravel'
$ext = php -m
foreach ($e in 'pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'fileinfo', 'curl', 'bcmath', 'intl', 'zip') {
    if ($ext -contains $e) { Write-Ok $e } else { Write-Warn "$e non chargée" }
}

Write-Step "Variables d'environnement (utilisateur / machine)"
foreach ($n in 'JAVA_HOME', 'ANDROID_HOME', 'ANDROID_SDK_ROOT') {
    $u = [Environment]::GetEnvironmentVariable($n, 'User'); $m = [Environment]::GetEnvironmentVariable($n, 'Machine')
    if ($u -and (Test-Path $u)) { Write-Ok "$n (utilisateur) = $u" } elseif ($u) { Write-Err "$n (utilisateur) = $u : dossier inexistant" } else { Write-Warn "$n (utilisateur) non défini" }
    if ($m -and -not (Test-Path $m)) { Write-Warn "$n (machine) = $m : dossier inexistant (correction administrateur, voir docs/setup/KNOWN_ISSUES.md)" }
}
$adbs = @(where.exe adb 2>$null)
if ($adbs.Count -gt 1) { Write-Warn "Plusieurs adb dans le PATH : $($adbs -join ' | ') (les scripts forcent celui du SDK)" }

Write-Step 'Ports'
foreach ($p in @(@{ Port = $CC.MySqlPort; Name = 'MySQL 8.4 CAMPUS CONNECT' }, @{ Port = $CC.ApiPort; Name = 'API Laravel' }, @{ Port = $CC.WebPort; Name = 'Vite' }, @{ Port = 3306; Name = 'MariaDB XAMPP (hors projet)' })) {
    $c = Get-NetTCPConnection -LocalPort $p.Port -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($c) { Write-Ok ("{0,-5} occupé : {1} (PID {2}, {3})" -f $p.Port, $p.Name, $c.OwningProcess, (Get-Process -Id $c.OwningProcess -ErrorAction SilentlyContinue).ProcessName) }
    else { Write-Host ("  [ ]  {0,-5} libre : {1}" -f $p.Port, $p.Name) }
}

Write-Step 'Téléphone Android (USB)'
$devs = @(& "$($CC.AndroidSdk)\platform-tools\adb.exe" devices | Select-Object -Skip 1 | Where-Object { $_ -match '\S' })
if (-not $devs) { Write-Host '  [ ]  Aucun téléphone branché (facultatif ; nécessaire pour .\scripts\start-mobile.ps1)' }
foreach ($d in $devs) {
    if ($d -match '\sdevice$') { Write-Ok "Téléphone prêt : $d" }
    elseif ($d -match 'unauthorized') { Write-Warn "Téléphone non autorisé : accepter le débogage USB sur l'écran ($d)" }
    else { Write-Warn "Appareil dans un état inattendu : $d" }
}

if ($missing) { Write-Err "$missing outil(s) obligatoire(s) manquant(s)"; exit 1 }
Write-Ok 'Environnement complet'
