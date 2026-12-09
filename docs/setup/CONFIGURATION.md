# Configuration — CAMPUS CONNECT

Aucun secret n'est versionné. Les mots de passe locaux ont été générés aléatoirement pendant l'installation et vivent uniquement dans les fichiers ignorés listés ci-dessous.

## 1. MySQL 8.4 (instance dédiée, hors dépôt)

| Élément | Valeur |
|---|---|
| Binaires | `C:\Program Files\MySQL\MySQL Server 8.4\bin` (déjà installés sur la machine) |
| Dossier de l'instance | `%LOCALAPPDATA%\CampusConnect\mysql84\` |
| Configuration | `my.ini` : `port=3307`, `bind-address=127.0.0.1`, `mysqlx=OFF`, `character-set-server=utf8mb4`, `collation-server=utf8mb4_0900_ai_ci`, `default-time-zone=+00:00`, `sql_mode` strict, `innodb_buffer_pool_size=256M` |
| Données | `data\` |
| Journal | `logs\mysqld.err` |
| Identifiants root | `client-root.cnf` (ACL : utilisateur courant uniquement) |
| Identifiants application | `client-app.cnf` (utilisateur `campus_connect`) |
| Bases | `campus_connect_dev`, `campus_connect_test` |
| Utilisateur | `campus_connect@localhost` et `campus_connect@127.0.0.1`, droits `ALL` sur ces deux bases uniquement |

L'instance n'est **pas** un service Windows (pas de droits administrateur nécessaires) : elle se lance avec `.\scripts\mysql-start.ps1` et s'arrête avec `.\scripts\mysql-start.ps1 -Stop`. Sous Windows, MySQL 8 apparaît comme **deux** processus `mysqld.exe` (un processus moniteur parent + le serveur) : c'est normal.

Connexion manuelle :
```powershell
& 'C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe' --defaults-extra-file="$env:LOCALAPPDATA\CampusConnect\mysql84\client-app.cnf" campus_connect_dev
```
Toujours utiliser les options longues (`--host=127.0.0.1 --port=3307`) : PowerShell découpe mal `-h127.0.0.1`.

## 2. Backend — `backend/.env`

Créé depuis `.env.example` (versionné, mot de passe vide). Valeurs spécifiques :

```dotenv
APP_NAME="CAMPUS CONNECT"
APP_ENV=local
APP_URL=http://localhost:8000
APP_LOCALE=fr
APP_FALLBACK_LOCALE=fr
APP_FAKER_LOCALE=fr_FR

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=campus_connect_dev
DB_USERNAME=campus_connect
DB_PASSWORD=            # voir client-app.cnf

SESSION_DRIVER=database
SESSION_DOMAIN=localhost
CACHE_STORE=database
QUEUE_CONNECTION=database

FRONTEND_URL=http://localhost:5173
SANCTUM_STATEFUL_DOMAINS=localhost:5173,localhost:4173
# CORS_ALLOWED_ORIGINS=   (liste séparée par des virgules ; à défaut FRONTEND_URL)
```

Recréer un `.env` sur un autre poste :
```powershell
cd backend
copy .env.example .env
php artisan key:generate
# renseigner DB_PASSWORD, puis
php artisan migrate
```

Tests (`phpunit.xml`) : `DB_CONNECTION=mysql`, `DB_DATABASE=campus_connect_test` (base réelle, réinitialisée par `RefreshDatabase`).

### CORS — `config/cors.php`
- chemins : `api/*`, `sanctum/csrf-cookie`
- origines : `CORS_ALLOWED_ORIGINS` ou `FRONTEND_URL`
- méthodes : GET, POST, PUT, PATCH, DELETE, OPTIONS
- en-têtes autorisés : Accept, Authorization, Content-Type, X-Requested-With, X-XSRF-TOKEN, X-Request-Id
- en-têtes exposés : X-Request-Id, Retry-After
- `supports_credentials=true`, `max_age=600`

### Sanctum
- `bootstrap/app.php` : `$middleware->statefulApi()` → les requêtes venant d'un domaine de `SANCTUM_STATEFUL_DOMAINS` sont authentifiées par cookie de session + CSRF.
- `User` utilise `HasApiTokens` → jetons personnels révocables pour le mobile (table `personal_access_tokens`).
- Aucune route d'authentification n'est encore créée (phase fonctionnelle).

## 3. Web — `frontend-web/`

| Fichier | Versionné | Contenu |
|---|---|---|
| `.env.example` | oui | modèle |
| `.env.development` | oui | `VITE_API_BASE_URL=http://localhost:8000`, `VITE_API_PREFIX=/api/v1`, `VITE_APP_ENV=development` |
| `.env.production` | oui | `VITE_API_BASE_URL=` (même origine, à définir au déploiement), `VITE_API_PREFIX=/api/v1`, `VITE_APP_ENV=production` |
| `.env.*.local` | non | surcharges personnelles |

Les variables `VITE_*` sont **publiques** (incluses dans le bundle) : n'y mettre aucun secret.

`vite.config.ts` : `host: 'localhost'`, `port: 5173`, `strictPort: true`, alias `@` → `src`.

## 4. Mobile — `mobile/env/*.json`

| Fichier | APP_ENV | API_BASE_URL |
|---|---|---|
| `env/dev.json` | dev | `http://127.0.0.1:8000` (téléphone USB → PC via `adb reverse`) |
| `env/test.json` | test | `http://127.0.0.1:8000` (à remplacer par le serveur de recette quand il existera) |
| `env/prod.json` | prod | `https://api.example.invalid` (**placeholder** : URL de production non fournie) |

Utilisation : `flutter run --dart-define-from-file=env/dev.json`. Sans fichier, `AppEnv` retombe sur `dev` / `http://127.0.0.1:8000`.

**Téléphone en USB (méthode retenue)** : `.\scripts\start-mobile.ps1` exécute `adb reverse tcp:8000 tcp:8000`, puis `flutter run`. Sur le téléphone, `127.0.0.1:8000` est relayé vers l'API du PC : aucun réglage réseau ni pare-feu.

Variante sans câble, même Wi-Fi : créer `env/device.json` (non versionné conseillé) avec l'IP locale du PC, lancer l'API avec `php artisan serve --host=0.0.0.0 --port=8000`, et ajouter cette IP à `network_security_config.xml` (debug). Le pare-feu Windows demandera une autorisation (action humaine).

## 5. Variables d'environnement Windows

Modifiées au niveau **utilisateur** (sans droits administrateur), après sauvegarde dans `scripts/.env-backup/env-20261207-160503.json` (ignoré par Git) :

| Variable | Avant | Après |
|---|---|---|
| `JAVA_HOME` | absente (machine : `C:\Program Files\Java\jdk-17\bin`, inexistant) | `C:\Program Files\Android\Android Studio\jbr` |
| `ANDROID_HOME` | absente | `%LOCALAPPDATA%\Android\Sdk` |
| `ANDROID_SDK_ROOT` | absente | `%LOCALAPPDATA%\Android\Sdk` |
| `Path` (utilisateur) | entrées mortes | `Sdk\platform-tools` et `Sdk\cmdline-tools\latest\bin` en tête, entrées inexistantes retirées |

Les variables **machine** (JAVA_HOME invalide, `C:\adb\platform-tools`) n'ont pas été modifiées : droits administrateur requis, voir [KNOWN_ISSUES.md](KNOWN_ISSUES.md). Les scripts `scripts/*.ps1` imposent de toute façon les bonnes valeurs pour leur propre processus.

Les nouvelles valeurs utilisateur ne s'appliquent qu'aux **terminaux ouverts après** la modification (redémarrer VS Code).
