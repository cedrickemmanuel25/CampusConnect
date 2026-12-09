# Commandes de développement — CAMPUS CONNECT (Windows)

Toutes les commandes se lancent depuis la racine du projet, dans PowerShell. Si la stratégie d'exécution bloque les scripts : `powershell -ExecutionPolicy Bypass -File .\scripts\<script>.ps1`.

## Scripts `scripts/`

| Script | Rôle |
|---|---|
| `start-dev.ps1` | MySQL + API + file de travaux + outbox + Web (fenêtres séparées) et vérifie `/api/v1/health` et Vite. `-Mobile` ajoute Flutter sur le téléphone USB, `-NoWeb` saute le Web |
| `mysql-start.ps1` | Démarre MySQL 8.4 (port 3307) en arrière-plan ; `-Stop` l'arrête proprement |
| `start-backend.ps1` | MySQL puis `php artisan serve --host=127.0.0.1 --port=8000` (`-Port` modifiable) |
| `start-workers.ps1` | Processus de fond : `-Kind queue` (`php artisan queue:work`, imports, calculs de jury) ou `-Kind outbox` (`php artisan campus:outbox --loop`, notifications) |
| `start-web.ps1` | `npm run dev` (http://localhost:5173) ; `npm ci` si `node_modules` absent |
| `start-mobile.ps1` | Téléphone USB : vérifie l'autorisation, `adb reverse tcp:8000 tcp:8000`, puis `flutter run --dart-define-from-file=env/<Env>.json` (`-Env dev|test|prod`, `-Device`) |
| `check-env.ps1` | Outils, versions, extensions PHP, variables d'environnement, ports, téléphone USB (lecture seule) |
| `check-deps.ps1` | Dépendances Composer / npm / pub et fraîcheur des tokens ; `-Install` installe ce qui manque |
| `check-mysql.ps1` | Port, version, bases, connexion de l'utilisateur applicatif, état des migrations |
| `generate-tokens.ps1` | Régénère CSS / TS / Dart depuis `design-tokens/tokens.json` |
| `_common.ps1` | Chemins et fonctions partagés (dot-sourcé ; impose JAVA_HOME = JBR et l'adb du SDK) |

Arrêt complet : fermer les fenêtres « CAMPUS CONNECT - API / Web / Mobile », puis `.\scripts\mysql-start.ps1 -Stop`.

## Backend (`cd backend`)

```powershell
php artisan serve --host=127.0.0.1 --port=8000   # serveur
php artisan test                                 # tests (base campus_connect_test)
php artisan migrate                              # migrations
php artisan migrate:status
php artisan route:list --path=api
php artisan pail                                 # logs en direct
vendor\bin\pint                                  # formatage PHP
php artisan config:clear; php artisan cache:clear
php artisan queue:work                           # file de travaux (ou scripts\start-workers.ps1 -Kind queue)
php artisan campus:outbox --loop                 # notifications (ou scripts\start-workers.ps1 -Kind outbox)
php artisan campus:bootstrap-central <email> central_security --first-name=<prénom> --last-name=<nom>
                                                 # amorce un rôle central sensible vacant (mot de passe demandé, masqué)
```

Sonde : `curl.exe http://localhost:8000/api/v1/health` → `{"status":"ok",...,"database":"ok"}` (503 si la base est injoignable).

## Web (`cd frontend-web`)

```powershell
npm run dev            # http://localhost:5173
npm run build          # tsc -b + vite build → dist/
npm run preview        # http://localhost:4173
npm run typecheck
npm run lint           # ESLint (signale aussi les couleurs hex en dur)
npm run lint:fix
npm run format         # Prettier
npm run format:check
```

## Mobile (`cd mobile`)

```powershell
flutter pub get
flutter analyze
flutter test
flutter run --dart-define-from-file=env/dev.json              # téléphone (après adb reverse tcp:8000 tcp:8000)
flutter build apk --debug --dart-define-from-file=env/dev.json
flutter build apk --release --dart-define-from-file=env/prod.json   # nécessite une clé de signature (non créée)
flutter devices
flutter doctor -v
```

Téléphone :
```powershell
& "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" devices          # doit afficher « <série>  device »
& "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" reverse tcp:8000 tcp:8000
& "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" reverse --list
```

iOS (sur macOS uniquement) : `cd mobile; flutter pub get; cd ios; pod install; cd ..; flutter run --dart-define-from-file=env/dev.json`.

## Design tokens

```powershell
.\scripts\generate-tokens.ps1        # après toute modification de design-tokens/tokens.json
node scripts\clean-figma-svg.mjs     # re-nettoie les illustrations exportées de Figma → design-assets/illustrations/clean/
```

## Export Figma local (sans quota MCP)

```powershell
cd tools\nexus-design-exporter; npm install; npm run build; cd ..\..   # compile le plugin (dist\)
# Figma Desktop › Plugins › Development › Import plugin from manifest… → tools\nexus-design-exporter\manifest.json
# puis lancer le plugin, enregistrer le ZIP dans figma-export\
.\scripts\figma-export-unpack.ps1    # décompresse le dernier ZIP de figma-export\ et affiche le bilan
```

Voir `tools/nexus-design-exporter/README.md`.

## MySQL

```powershell
.\scripts\check-mysql.ps1
& 'C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe' --defaults-extra-file="$env:LOCALAPPDATA\CampusConnect\mysql84\client-app.cnf" campus_connect_dev
Get-Content "$env:LOCALAPPDATA\CampusConnect\mysql84\logs\mysqld.err" -Tail 30
```
