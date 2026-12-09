# Dépendances — CAMPUS CONNECT

Versions **réellement installées** au 2026-12-07 (relevées par `composer show --direct`, `npm ls --depth=0`, `pubspec.lock`). Toutes gratuites et open source ; aucun outil payant.

## Backend — `backend/composer.json` (verrouillé par `composer.lock`)

| Paquet | Version | Rôle |
|---|---|---|
| laravel/framework | 13.45.0 | Framework |
| laravel/sanctum | 4.5.0 | Auth SPA (cookie + CSRF) et jetons mobiles — ajouté par `php artisan install:api` |
| laravel/tinker | 3.2.0 | Console REPL |
| *dev* laravel/pail | 1.3.0 | Suivi des logs |
| *dev* laravel/pint | 1.32.3 | Formatage PHP |
| *dev* phpunit/phpunit | 12.5.47 | Tests |
| *dev* mockery/mockery | 1.6.15 | Doublures de test |
| *dev* nunomaduro/collision | 8.9.6 | Rapports d'erreurs CLI |
| *dev* fakerphp/faker | 1.24.1 | Fourni par le squelette Laravel. **Ne pas l'utiliser pour créer des données métier fictives.** |

Extensions PHP 8.4.6 vérifiées : pdo_mysql, mbstring, openssl, tokenizer, xml, ctype, fileinfo, curl, bcmath, intl, zip.

## Web — `frontend-web/package.json` (verrouillé par `package-lock.json`)

| Paquet | Version | Rôle |
|---|---|---|
| react / react-dom | 19.3.1 | UI |
| react-router | 8.5.3 | Routage (`createBrowserRouter`, `RouterProvider` de `react-router/dom`) |
| axios | 1.22.0 | Client HTTP (cookies + XSRF) |
| @fontsource-variable/sora | 5.3.1 | Police Sora embarquée (woff2) |
| @fontsource-variable/plus-jakarta-sans | 5.3.1 | Police Plus Jakarta Sans embarquée |
| *dev* vite | 8.4.1 | Serveur de dev et build |
| *dev* @vitejs/plugin-react | 6.3.1 | JSX / Fast Refresh |
| *dev* typescript | 6.0.3 (`~6.0.3`) | Typage — **épinglé** : typescript-eslint 8.74 exige `<6.1.0` |
| *dev* eslint | 10.16.0 | Lint (flat config) |
| *dev* @eslint/js | 10.0.1 | Règles recommandées |
| *dev* typescript-eslint | 8.74.0 | Lint TypeScript |
| *dev* eslint-plugin-react-hooks | 7.1.1 | Règles des hooks |
| *dev* eslint-plugin-react-refresh | 0.5.8 | Fast Refresh |
| *dev* eslint-config-prettier | 10.1.9 | Désactive les règles de style en conflit |
| *dev* prettier | 3.10.2 | Formatage |
| *dev* globals | 17.15.0 | Globales navigateur |
| *dev* @types/react · @types/react-dom · @types/node | 19.3.3 · 19.3.0 · 26.6.11 | Types |

Node.js 24.22.1 / npm 11.19.1.

## Mobile — `mobile/pubspec.yaml` (verrouillé par `pubspec.lock`)

| Paquet | Version | Rôle |
|---|---|---|
| go_router | 18.1.5 | Navigation déclarative |
| flutter_riverpod | 3.5.0 | Gestion d'état / injection |
| dio | 5.11.1 | Client HTTP |
| flutter_secure_storage | 11.2.0 | Jetons Sanctum (Keystore / Keychain) |
| flutter_svg | 2.5.1 | Logos et illustrations SVG |
| url_launcher | 6.3.3 | Ouverture de la plateforme Web dans le navigateur |
| file_picker | 13.5.0 | Pièces justificatives et photo de profil |
| device_info_plus | 13.3.0 | Nom de l'appareil des sessions natives |
| permission_handler | 13.1.1 | Autorisation système des notifications push (ACC-13), licence MIT |
| *dev* flutter_lints | 6.0.0 | Règles d'analyse |
| *dev* flutter_test | SDK | Tests |

Polices embarquées (`assets/fonts/`, licence SIL OFL 1.1, `Sora-OFL.txt` et `PlusJakartaSans-OFL.txt` inclus), téléchargées depuis le dépôt officiel `github.com/google/fonts` :
- `Sora-Variable.ttf` (axe `wght`)
- `PlusJakartaSans-Variable.ttf`, `PlusJakartaSans-Italic-Variable.ttf` (axe `wght`)

Flutter 3.47.9 (stable) / Dart 3.13.7.

## Android (build)

| Élément | Version |
|---|---|
| Gradle (wrapper) | 9.3.1 |
| Android Gradle Plugin | 9.1.0 |
| Kotlin Android | 2.4.0 |
| Java source/target | 17 (compilé par le JBR 21.0.7 d'Android Studio) |
| compileSdk / targetSdk / minSdk | valeurs par défaut de Flutter 3.47 (`flutter.*SdkVersion`) |

Paquets SDK présents : platforms 33, 34, 35, 36, 37.0 ; build-tools 35.0.0, 36.0.0, 36.1.0 ; platform-tools 37.0.3 ; cmdline-tools 17.0 ; NDK 27.0.12077973 et 28.2.13676358 ; CMake 3.22.1. L'image système android-35 et le paquet `emulator`, installés pour la vérification, ont été désinstallés le 2026-12-07 (tests sur téléphone physique).

## Générateurs internes (sans dépendance)

- `scripts/generate-tokens.mjs` (Node, modules natifs uniquement)
- `scripts/clean-figma-svg.mjs` (Node, modules natifs uniquement)

## Mises à jour

```powershell
composer outdated --direct --working-dir=backend
npm outdated --prefix frontend-web
cd mobile; flutter pub outdated
```
Ne pas monter TypeScript en 6.1+ tant que typescript-eslint ne l'accepte pas.
