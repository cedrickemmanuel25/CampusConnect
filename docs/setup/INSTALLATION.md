# Installation — CAMPUS CONNECT

Ce document décrit (1) ce qui a été réellement fait sur le poste le 2026-12-07 et (2) comment reproduire l'installation sur un autre poste Windows.

## 1. Ce qui a été fait

### 1.1 Audit
Contrôle de chaque outil (`Get-Command`, `--version`), des variables utilisateur et machine, des ports, de l'accélération de l'émulateur et `flutter doctor -v`. Résultat détaillé : [ENVIRONMENT.md](ENVIRONMENT.md).
**Tous les outils de développement étaient déjà installés** ; aucun n'a été réinstallé.

### 1.2 Installations et mises à jour effectuées

| Action | Commande | Source |
|---|---|---|
| Image système Android 15 x86_64 | `sdkmanager --install "system-images;android-35;google_apis;x86_64"` | dépôt officiel Google (sdkmanager) |
| Mise à jour platform-tools 36 → 37.0.3 | `sdkmanager --install "platform-tools"` | idem |
| Création de l'AVD (**supprimé depuis**, voir ci-dessous) | `avdmanager create avd -n CampusConnect_API35 -k "system-images;android-35;google_apis;x86_64" -d pixel_5` puis `config.ini` : `hw.ramSize=2048`, `vm.heapSize=256M`, `disk.dataPartition.size=4G` | — |
| Variables utilisateur | `JAVA_HOME`, `ANDROID_HOME`, `ANDROID_SDK_ROOT`, nettoyage du `Path` utilisateur (sauvegarde préalable dans `scripts/.env-backup/`) | — |
| Polices Flutter | `Sora[wght].ttf`, `PlusJakartaSans[wght].ttf`, `PlusJakartaSans-Italic[wght].ttf` et leurs licences, enregistrés dans `mobile/assets/fonts/` sous `Sora-Variable.ttf`, `PlusJakartaSans-Variable.ttf`, `PlusJakartaSans-Italic-Variable.ttf`, `Sora-OFL.txt`, `PlusJakartaSans-OFL.txt` | `raw.githubusercontent.com/google/fonts/main/ofl` (officiel, SIL OFL 1.1) |

`flutter config --jdk-dir` pointait déjà sur le JBR d'Android Studio : non modifié.

**2026-12-07, à la demande du porteur de projet** : l'AVD (`avdmanager delete avd`), l'image système et le paquet `emulator` (`sdkmanager --uninstall`) ont été supprimés (≈ 8,7 Go). Les tests mobiles se font sur un téléphone Android physique en USB.

Aucun outil payant, aucun droit administrateur utilisé, aucun redémarrage nécessaire.

### 1.3 Instance MySQL 8.4 dédiée
Le serveur MySQL 8.4.6 était installé mais sans instance utilisable (le port 3306 étant pris par MariaDB XAMPP). Création d'une instance utilisateur :

```powershell
$base = "$env:LOCALAPPDATA\CampusConnect\mysql84"
# my.ini écrit (port 3307, bind 127.0.0.1, utf8mb4_0900_ai_ci, UTC, sql_mode strict)
& 'C:\Program Files\MySQL\MySQL Server 8.4\bin\mysqld.exe' --defaults-file="$base\my.ini" --initialize-insecure --console
.\scripts\mysql-start.ps1
# puis, via un fichier SQL exécuté avec mysql.exe --host=127.0.0.1 --port=3307 :
#   ALTER USER 'root'@'localhost' IDENTIFIED BY '<aléatoire>';
#   CREATE DATABASE campus_connect_dev  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
#   CREATE DATABASE campus_connect_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
#   CREATE USER 'campus_connect'@'localhost' / '@127.0.0.1' IDENTIFIED BY '<aléatoire>';
#   GRANT ALL ON campus_connect_dev.* / campus_connect_test.* TO 'campus_connect'@...;
```
Les mots de passe sont dans `client-root.cnf` / `client-app.cnf` (droits NTFS limités à l'utilisateur). La connexion root sans mot de passe a été vérifiée comme refusée.

### 1.4 Initialisation des applications

**Backend**
```powershell
composer create-project laravel/laravel backend
cd backend
php artisan install:api          # Sanctum + routes/api.php + migration personal_access_tokens
# .env : MySQL 3307, locale fr, FRONTEND_URL, SANCTUM_STATEFUL_DOMAINS, SESSION_DOMAIN
# config/cors.php, bootstrap/app.php (statefulApi, erreurs JSON), HealthController, HealthTest
php artisan migrate              # tables du framework uniquement
php artisan test
```
`database/database.sqlite` (créé par le squelette) a été supprimé : la configuration est MySQL.

**Web**
```powershell
npm create vite@latest frontend-web -- --template react-ts
cd frontend-web
npm install react-router axios @fontsource-variable/sora @fontsource-variable/plus-jakarta-sans
npm install -D prettier eslint-config-prettier typescript@~6.0.3
# eslint.config.js, .prettierrc.json, vite.config.ts (alias @, port 5173 strict), .env.*,
# arborescence src/, client HTTP, écran technique DevStatus ; fichiers de démonstration du gabarit retirés
```

**Mobile**
```powershell
flutter create --org ci.campusconnect --project-name campus_connect --platforms android,ios mobile
cd mobile
flutter pub add go_router dio flutter_riverpod flutter_secure_storage flutter_svg
flutter pub add dev:flutter_lints
# pubspec (assets, polices), lib/ (app, core, dev, features, shared), env/*.json,
# AndroidManifest (INTERNET, libellé), network_security_config debug, Info.plist (ATS, nom affiché)
```

**Design system** : `design-tokens/tokens.json` rédigé depuis `docs/design/DESIGN_SYSTEM.md`, puis `node scripts/generate-tokens.mjs`. Illustrations Figma nettoyées (`node scripts/clean-figma-svg.mjs`) et copiées dans les deux applications.

## 2. Reproduire sur un nouveau poste Windows

### Prérequis (installateurs officiels, gratuits)
| Outil | Source officielle |
|---|---|
| Git | https://git-scm.com/download/win |
| PHP 8.4 x64 NTS (+ extensions listées dans ENVIRONMENT.md) | https://windows.php.net/download |
| Composer | https://getcomposer.org/Composer-Setup.exe |
| Node.js 24 LTS | https://nodejs.org |
| MySQL Community Server 8.4 LTS | https://dev.mysql.com/downloads/mysql/ |
| Flutter SDK (stable) | https://docs.flutter.dev/get-started/install/windows |
| Android Studio (fournit JBR + SDK) | https://developer.android.com/studio |
| VS Code | https://code.visualstudio.com |

### Étapes
```powershell
# 1. SDK Android
sdkmanager --install "platform-tools" "platforms;android-36" "build-tools;36.1.0"
sdkmanager --licenses
flutter config --jdk-dir "C:\Program Files\Android\Android Studio\jbr"

# 2. MySQL : reproduire le §1.3 (instance 3307, bases, utilisateur)

# 3. Dépendances des applications
.\scripts\check-deps.ps1 -Install

# 4. Backend
cd backend; copy .env.example .env; php artisan key:generate   # puis renseigner DB_PASSWORD
php artisan migrate; php artisan test; cd ..

# 5. Tokens et vérifications
.\scripts\generate-tokens.ps1
.\scripts\check-env.ps1
.\scripts\start-dev.ps1 -Mobile     # téléphone branché en USB, débogage USB activé
```
