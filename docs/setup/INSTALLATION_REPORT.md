# Rapport d'installation — Phase 2 — CAMPUS CONNECT

Date : 2026-12-07 · Poste : Windows 11 Pro 23H2, i5-8250U, 8 Go RAM · Session utilisateur standard (sans élévation)

## 1. Synthèse

| Domaine | État | Preuve |
|---|---|---|
| Outils de la machine | ✅ complets | `check-env.ps1` → sortie 0 ; `flutter doctor -v` sans erreur |
| MySQL 8.4 (3307) | ✅ | `check-mysql.ps1` → 8.4.6, utf8mb4, 2 bases, connexion applicative OK |
| Backend Laravel | ✅ | `php artisan test` → 5 tests, 13 assertions ; `/api/v1/health` → 200 |
| Front Web | ✅ | typecheck, lint, Prettier, build OK ; navigateur → API OK (CORS + cookies + CSRF) |
| Flutter | ✅ | `flutter analyze` 0 problème ; `flutter test` 2/2 |
| Compilation Android | ✅ | `flutter build apk --debug` → `app-debug.apk` |
| Lancement de l'app sur Android | ✅ (émulateur, puis supprimé) | `start-emulator.ps1` : AVD prêt en 56 s ; `start-mobile.ps1` : app installée et lancée (« Flutter run key commands », VM Service actif). L'émulateur a ensuite été supprimé à la demande du porteur de projet |
| Réseau téléphone physique → API | ⏳ à tester | aucun téléphone branché au moment du rapport ; tunnel `adb reverse` prêt dans `start-mobile.ps1` |
| Scripts Windows | ✅ | 11 scripts, UTF-8 BOM, 0 erreur d'analyse ; exécutés réellement (§4) |
| Documentation | ✅ | `docs/setup/` : 8 documents |

## 2. Installations réalisées

Tous les outils étaient déjà présents ; **aucun n'a été réinstallé**. Seuls ont été ajoutés :
- `system-images;android-35;google_apis;x86_64` et la mise à jour `platform-tools` 37.0.3 (sdkmanager officiel) ;
- l'AVD `CampusConnect_API35` (supprimé ensuite avec l'image système et le paquet `emulator`, ≈ 8,7 Go) ;
- une instance MySQL 8.4 dédiée (port 3307), à partir des binaires déjà installés ;
- les variables utilisateur `JAVA_HOME`, `ANDROID_HOME`, `ANDROID_SDK_ROOT` et le nettoyage du `Path` utilisateur (sauvegarde préalable) ;
- les dépendances des trois applications (Composer, npm, pub) et les polices OFL.

Aucun outil payant, aucun droit administrateur, aucun redémarrage.

## 3. Tests réalisés et résultats réels

### 3.1 Environnement
```
check-env.ps1  → Git 2.47.1 · PHP 8.4.6 · Composer 2.9.2 · Node 24.22.1 · npm 11.19.1 · TypeScript 6.0.3
                 MySQL 8.4.6 · Java 21.0.7 (JBR) · Flutter 3.47.9 · Dart 3.13.7 · adb 37.0.3
                 emulator 37.2.12 (désinstallé depuis) · sdkmanager 17.0 · VS Code 1.149.0
                 11/11 extensions PHP · AVD présent · WHPX utilisable · EXIT=0
flutter doctor -v → [√] Flutter, Windows, Android toolchain (licences acceptées), Chrome, VS Build Tools,
                    Connected device, Network resources ; 1 avertissement : plusieurs adb (KNOWN_ISSUES A2)
```

### 3.2 Base de données
```
check-mysql.ps1 → Port 3307 en écoute · Version 8.4.6 · utf8mb4
                  campus_connect_dev / campus_connect_test présentes
                  Laravel connecté ; migrations : 4 exécutées, 0 en attente · EXIT=0
Tables (dev) : cache, cache_locks, failed_jobs, job_batches, jobs, migrations,
               password_reset_tokens, personal_access_tokens, sessions, users (framework uniquement)
collation utf8mb4_0900_ai_ci · time_zone +00:00 · sql_mode strict
```

### 3.3 Backend
```
php artisan test → 5 passed (13 assertions)
  ✓ health endpoint reports api and database status
  ✓ cors allows the web frontend with credentials
  ✓ unknown api route returns json not html
  ✓ the application returns a successful response
  ✓ that true is true (test unitaire du squelette Laravel)
start-dev.ps1 → GET /api/v1/health → 200
  {"status":"ok","service":"campus-connect-api","api_version":"v1","database":"ok",...}
```

### 3.4 Web (navigateur Chromium piloté par Playwright, http://localhost:5173)
```
npm run typecheck → 0 erreur · npm run lint → 0 · npm run format:check → conforme
npm run build → OK en 1,04 s (JS 375 kB / 121 kB gzip, CSS 7,8 kB, polices woff2 embarquées)
Page : « Statut : Connectée (base de données : ok) »
GET /sanctum/csrf-cookie (credentials) → 204, cookie XSRF-TOKEN posé
GET /api/v1/health (credentials, cross-origin 5173 → 8000) → 200
GET /api/v1/does-not-exist → 404 application/json
Console : aucune erreur hors le 404 volontaire
```

### 3.5 Flutter / Android
```
flutter analyze → No issues found
flutter test → All tests passed! (2 : « Le thème NEXUS utilise les tokens Figma (Cobalt, Porcelain, Graphite) »,
               « Les tokens Figma sont reproduits à l'identique »)
flutter build apk --debug --dart-define-from-file=env/dev.json → √ app-debug.apk (523 s, 1er build Gradle)
start-emulator.ps1 → « Émulateur prêt en 56 s » (Pixel 5, Android 15, WHPX)
start-mobile.ps1 -Env dev → Syncing files to device sdk gphone64 x86 64… 17,3 s → « Flutter run key commands » + Dart VM Service
→ ensuite : AVD, image système et paquet emulator supprimés (demande du porteur de projet) ;
  les tests mobiles se feront sur téléphone physique en USB (adb reverse tcp:8000 tcp:8000).
```

### 3.6 Dépendances
```
check-deps.ps1 → composer.json valide · Laravel 13.45.0 · Sanctum 4.5.0
                 20 dépendances npm directes cohérentes avec package-lock.json
                 pub get effectué · tokens.css / tokens.ts / nexus_tokens.g.dart à jour · EXIT=0
flutter pub outdated → dépendances directes à jour (hors cupertino_icons 1.0.9 → 2.0.0, gabarit) ;
                       10 transitives plus récentes bloquées par les contraintes du SDK Flutter
```

## 4. Scripts testés

| Script | Exécuté | Résultat |
|---|---|---|
| `check-env.ps1` | oui | EXIT 0 (bogue initial corrigé : `Select-Object -First 1` interrompait les exécutables natifs) |
| `check-mysql.ps1` | oui | EXIT 0 |
| `check-deps.ps1` | oui | EXIT 0 |
| `start-dev.ps1` | oui | MySQL déjà actif, fenêtres API et Web ouvertes, santé 200, Vite répond |
| `mysql-start.ps1` | oui (phase d'installation) | démarrage et arrêt OK |
| `start-backend.ps1`, `start-web.ps1` | oui, via `start-dev.ps1` | serveurs actifs |
| `start-emulator.ps1` | oui | émulateur prêt en 56 s — **script supprimé avec l'émulateur** |
| `start-mobile.ps1` | oui (version émulateur) | application lancée ; **réécrit pour le téléphone USB**, à retester quand le téléphone sera branché |
| `generate-tokens.ps1` | générateur Node exécuté ; le script appelle le même générateur | fichiers à jour |

## 5. Corrections effectuées pendant la phase

| Problème | Correction |
|---|---|
| `sdkmanager` : « JAVA_HOME is set to an invalid directory » | `JAVA_HOME` utilisateur → JBR d'Android Studio (après sauvegarde) |
| `mysql -h127.0.0.1` mal découpé par PowerShell | options longues `--host=… --port=…` + fichiers `.cnf` |
| Accents corrompus dans les scripts | scripts réenregistrés en UTF-8 avec BOM |
| `typescript-eslint` incompatible avec TypeScript 7 | TypeScript épinglé `~6.0.3` |
| Bloc ATS inséré 4 fois dans `Info.plist` | un seul bloc conservé, XML validé |
| `flutter analyze` : `unintended_html_in_doc_comment` | commentaire corrigé |
| `check-env.ps1` signalait des outils absents à tort | capture complète de la sortie avant filtrage |

## 6. Ce qui n'a PAS été fait (volontairement)

- Aucune table métier, aucun modèle métier, aucune route d'authentification.
- Aucun écran ACC, PUB ni espace métier ; seuls deux écrans **techniques** `DevStatus` (Web, Flutter) affichent l'état de l'API.
- Aucune donnée métier, fictive ou non.
- Aucune modification de Figma, du cahier des charges, de `docs/design/`.
- Aucune modification système nécessitant l'administrateur ; aucun commit Git.

## 7. Actions humaines restantes

Voir [KNOWN_ISSUES.md](KNOWN_ISSUES.md) — principalement : nettoyage des variables machine (admin, facultatif), trancher les décisions de design V2/V3/E4/V5/DS-topbar/marge mobile, exporter icônes et logo assemblé depuis Figma, fournir les URL de production, et un Mac pour iOS.
