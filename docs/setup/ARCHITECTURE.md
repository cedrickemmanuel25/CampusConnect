# Architecture technique — CAMPUS CONNECT

> Phase 2 : socle uniquement. Aucune table métier, aucun écran fonctionnel, aucun module métier.

## Vue d'ensemble

```
                         ┌──────────────────────────────┐
 Navigateur ─ cookie ──▶ │  backend/  Laravel 13 API     │ ──▶ MySQL 8.4 (127.0.0.1:3307)
 (localhost:5173)  CSRF  │  /api/v1/* · /sanctum/*       │      campus_connect_dev / _test
                         │  Sanctum : session Web        │
 Flutter ─ Bearer ─────▶ │          + jetons mobiles     │
 (téléphone USB,         └──────────────────────────────┘
```

Les trois applications sont **indépendantes** (dépendances, build et déploiement séparés) et partagent **uniquement** l'API Laravel et ses données. Aucun code n'est partagé entre le Web et Flutter : seuls les tokens de design sont générés depuis une source commune.

## Arborescence

```
Campus Connect/                     (nom demandé : CAMPUS-CONNECT, voir KNOWN_ISSUES)
├── backend/                        Laravel 13.45 — API REST
├── frontend-web/                   React 19 + TypeScript + Vite 8
├── mobile/                         Flutter 3.47 — Android + iOS
├── design-tokens/tokens.json       Source unique des tokens NEXUS
├── design-assets/                  Logos, illustrations (originales + clean/), photos, références Figma
├── docs/design/                    Analyse Figma (phase 1)
├── docs/setup/                     Ce dossier (phase 2)
├── scripts/                        PowerShell (Windows) + générateurs Node
├── CAMPUS_CONNECT_Cahier_des_charges_canaux_maquettes.pdf
├── .gitignore · README.md · CLAUDE.md
└── .vscode/extensions.json
```

## Backend — `backend/`

| Élément | Choix | Justification |
|---|---|---|
| Framework | Laravel 13.45.0 / PHP 8.4.6 | Version stable courante ; le cahier cite la doc 12.x (voir KNOWN_ISSUES) |
| Base | MySQL 8.4.6 LTS, utf8mb4_0900_ai_ci, UTC, `sql_mode` strict | Instance dédiée port 3307 |
| API | Préfixe `/api/v1`, noms de routes `api.v1.*` | Versionnement explicite |
| Auth | Sanctum 4.5 — `statefulApi()` | Cahier §11.2 : cookie HTTP-only + CSRF pour le Web, jetons révocables pour le mobile |
| Erreurs | JSON pour `api/*` et toute requête `Accept: application/json` | `bootstrap/app.php` → `shouldRenderJsonWhen` |
| CORS | Origine `FRONTEND_URL`, `supports_credentials=true` | `config/cors.php` |
| Session / cache / file | driver `database` | Pas de Redis requis en local |

Structure ajoutée (vide, prête) :
```
app/Http/Controllers/Api/V1/   HealthController.php (seul contrôleur : sonde technique)
app/Http/Requests/Api/V1/      validations futures
app/Http/Resources/V1/         ressources JSON futures
app/Policies/                  autorisations futures
app/Services/                  logique métier future
tests/Feature/Api/HealthTest.php
```

Routes existantes : `GET /up` (Laravel), `GET /api/v1/health`, `GET /sanctum/csrf-cookie`.
Tables : `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens`, `migrations` (migrations du framework uniquement).

### Backend — état au 2026-12-07 (API métier complète)

Les deux paragraphes précédents décrivent l'état **à l'installation** ; ils sont conservés pour l'historique.

- **Couverture** : toutes les routes du catalogue du cahier (modules AUTH, INST, ORG, ETU, ENS, TAB, EDT, NOT, RES, BIB, EXA, COM, MSG, ANN, PRO, DEM, NTF, STA, SUP, PUB, PAR, CAM, ASS, LMD, DOC, CEN) — liste complète dans [API.md](API.md) ; 110 migrations générées depuis le MPD (§13.5).
- **Découpage** : `app/Http/Controllers/Api/V1/<Module>/` (contrôleurs minces) · `app/Domain/<Domaine>/` (règles : accès et contexte actif, notes et jury, documents, modules/quotas, fichiers, notifications, audit) · `app/Models/` (générés depuis le MPD, sans logique) · `routes/api/{public,account,local,central}/*.php` chargés par `routes/api.php`.
- **Contextes** : groupe local `/institutions/{institution}` (`context:local` + `module` : un module désactivé répond 403 `MODULE_DISABLED`), groupe `/central` (`context:central`), routes de compte authentifiées sans établissement, routes publiques limitées en débit. Permissions : middleware `permission:a,b`, canal Web/natif contrôlé.
- **Invariants transverses** : révisions optimistes (`Revision`), idempotence par en-tête `Idempotency-Key`, audit en ajout seul (`audit_logs`), outbox transactionnelle → notifications internes (`campus:outbox`), fichiers privés servis par URL signée temporaire après contrôle du parent métier, réponses d'erreur `{"error":{code,message,fields,request_id}}`.
- **Processus de fond** : `queue:work` (base de données) et `campus:outbox --loop` ; planification `campus:outbox` chaque minute.
- **Tests** : `tests/Feature/Api/*` (60 tests, base `campus_connect_test`, transactions) — recettes T-xxx du cahier reprises dans les tests de chaque module.
- **Choix provisoires et écarts du MLD** : [KNOWN_ISSUES.md §D](KNOWN_ISSUES.md).

## Web — `frontend-web/`

```
src/
├── app/              router.tsx (createBrowserRouter), dev/DevStatus.tsx (écran technique)
├── components/       ui/ navigation/ forms/ overlays/   (vides)
├── layouts/          (vide)
├── pages/            (vide)
├── services/http/    client.ts : axios, withCredentials, withXSRFToken, ensureCsrfCookie(), toApiError()
├── services/api/     health.ts
├── hooks/            useApiHealth.ts
├── types/            api.ts
├── config/env.ts     VITE_API_BASE_URL, VITE_API_PREFIX, VITE_APP_ENV
├── styles/           tokens.css + tokens.ts (générés), global.css
└── assets/           brand/, illustrations/ (SVG nettoyés)
```

- Alias `@/` → `src/`.
- Toujours appeler l'API par `localhost` (et non `127.0.0.1`) : le cookie de session et `XSRF-TOKEN` sont liés au domaine `localhost` (`SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS`).
- Flux d'authentification prévu (non implémenté) : `ensureCsrfCookie()` puis `POST` de connexion ; ensuite toutes les requêtes portent le cookie de session.

## Mobile — `mobile/`

```
lib/
├── main.dart                  ProviderScope → CampusConnectApp
├── app/app.dart               MaterialApp.router + NexusTheme.light()
├── app/router.dart            routerProvider (go_router) : "/" → DevStatusScreen (technique)
├── core/config/app_env.dart   APP_ENV, API_BASE_URL, API_PREFIX (--dart-define-from-file)
├── core/network/              api_client.dart (Dio + Bearer), api_exception.dart
├── core/storage/              secure_token_storage.dart (flutter_secure_storage)
├── core/theme/                nexus_theme.dart, nexus_tokens.g.dart (généré)
├── core/providers.dart        providers Riverpod transverses
├── dev/dev_status_screen.dart écran technique
├── features/                  (vide) un dossier par module validé
└── shared/                    widgets/, models/ (vides)
env/dev.json · test.json · prod.json
assets/brand · assets/illustrations · assets/fonts (Sora, Plus Jakarta Sans + OFL.txt)
```

- Identifiant d'application : `ci.campusconnect.campus_connect` (Android `applicationId` / iOS bundle).
- Gestion d'état : Riverpod 3 ; navigation : go_router ; HTTP : Dio ; stockage sécurisé : Keystore Android / Keychain iOS.
- Android : `INTERNET` autorisé ; trafic HTTP en clair autorisé **en debug seulement** vers `localhost` et `127.0.0.1` (le téléphone atteint l'API du PC par `adb reverse tcp:8000 tcp:8000`) (`src/debug/res/xml/network_security_config.xml`). La release n'autorise que HTTPS.
- iOS : `NSAllowsLocalNetworking` (réseau local en clair uniquement), nom affiché « CAMPUS CONNECT ». Compilation iOS : macOS + Xcode requis.

## Design system NEXUS

`design-tokens/tokens.json` → `scripts/generate-tokens.mjs` →
- `frontend-web/src/styles/tokens.css` : variables `--cc-color-*`, `--cc-font-*`, `--cc-text-*`, `--cc-space-*`, `--cc-radius-*`, `--cc-shadow-*`, `--cc-duration-*`, `--cc-easing-*`, `--cc-layout-*`, `--cc-bp-*` + bloc `prefers-reduced-motion` ;
- `frontend-web/src/styles/tokens.ts` : points de rupture pour le JS ;
- `mobile/lib/core/theme/nexus_tokens.g.dart` : `NexusColors`, `NexusFonts`, `NexusTextStyles`, `NexusSpace`, `NexusRadius`, `NexusShadows`, `NexusDurations`, `NexusCurves`, `NexusLayout`.

Chaque token conserve son origine (`figma-variable`, `figma-style`, `observed`, `cahier`, `proposed`). Les décisions ouvertes (V2, V3, E4, V5, DS-topbar) sont listées dans `tokens.json → $meta.openDecisions` et dans [KNOWN_ISSUES.md](KNOWN_ISSUES.md).

## Ports

| Port | Service |
|---|---|
| 3306 | MariaDB 10.4 XAMPP (service Windows `mysql`) — **autres projets, non utilisé** |
| 3307 | MySQL 8.4 CAMPUS CONNECT (127.0.0.1 uniquement) |
| 8000 | API Laravel (`php artisan serve --host=127.0.0.1`) |
| 5173 / 4173 | Vite dev / preview |
| 5037 | Serveur adb (téléphone USB) |
