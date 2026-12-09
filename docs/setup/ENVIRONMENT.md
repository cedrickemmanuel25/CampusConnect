# Environnement technique — CAMPUS CONNECT

Audit réalisé le **2026-12-07** sur le poste de développement, puis revérifié par `scripts/check-env.ps1` (sortie 0).

## Machine

| Élément | Valeur |
|---|---|
| Système | Windows 11 Professionnel 23H2 (10.0.22631) |
| Processeur | Intel Core i5-8250U, 4 cœurs / 8 threads |
| Mémoire | 7,9 Go |
| Disque C: | 52 Go libres |
| Virtualisation | WHPX (Windows Hypervisor Platform) actif (plus utilisé : pas d'émulateur) |
| Shell | Windows PowerShell 5.1 ; stratégie d'exécution LocalMachine = Unrestricted |
| Droits | utilisateur standard (session non élevée) : aucune modification niveau machine effectuée |

## Outils

| Outil | Version | Emplacement | État |
|---|---|---|---|
| Git | 2.47.1.windows.1 | PATH | déjà présent ✔ |
| PHP | 8.4.6 (NTS x64) | `C:\php-8.4.6` (php.ini chargé) | déjà présent ✔ |
| Composer | 2.9.2 | `C:\ProgramData\ComposerSetup\bin` | déjà présent ✔ |
| Laravel Installer | 5.24.7 | global Composer | déjà présent (non utilisé : `composer create-project`) |
| Node.js | 24.22.1 | `C:\Program Files\nodejs` | déjà présent ✔ |
| npm | 11.19.1 | idem | déjà présent ✔ |
| TypeScript | 6.0.3 | local au projet (`frontend-web/node_modules`) | installé par npm |
| MySQL Server | 8.4.6 LTS | `C:\Program Files\MySQL\MySQL Server 8.4` | binaires déjà présents ; **instance dédiée créée** (port 3307) |
| MariaDB (XAMPP) | 10.4.32 | `C:\xampp\mysql`, service `mysql`, port 3306 | déjà présent, **non modifié**, non utilisé |
| Flutter | 3.47.9 stable | `C:\flutter` | déjà présent ✔ |
| Dart | 3.13.7 | inclus dans Flutter | ✔ |
| Android Studio | avec JBR 21.0.7 | `C:\Program Files\Android\Android Studio` | déjà présent ✔ |
| Java (utilisé) | OpenJDK 21.0.7 (JBR) | `…\Android Studio\jbr` | `JAVA_HOME` utilisateur (corrigé) + `flutter config --jdk-dir` (déjà configuré) |
| Java (autre) | JDK 23 (`javac 23.0.1`) | `C:\Program Files\Java\jdk-23` | déjà présent, non utilisé par le projet |
| Visual Studio Build Tools | 2022 17.14 | `C:\Program Files (x86)\Microsoft Visual Studio\2022\BuildTools` | déjà présent (non requis : pas de cible Windows desktop) |
| Google Chrome | 158 | — | déjà présent (tests navigateur) |
| Android SDK | — | `%LOCALAPPDATA%\Android\Sdk` | déjà présent ; complété (voir ci-dessous) |
| Platform-tools (adb) | 37.0.3 | SDK | **mis à jour** pendant cette phase |
| Android Emulator | — | — | **désinstallé le 2026-12-07** (tests sur téléphone physique) |
| cmdline-tools | 17.0 | SDK `cmdline-tools\latest` | déjà présent ✔ |
| Gradle | 9.3.1 | wrapper du projet (`mobile/android`) | téléchargé par le wrapper, pas d'installation globale nécessaire |
| VS Code | 1.149.0 | PATH | déjà présent ✔ |

### Extensions VS Code utiles (toutes déjà installées)
Dart 3.148.0 · Flutter 3.148.0 · PHP Intelephense 1.18.5 · Laravel 2.0.1 · ESLint 3.0.34 · Prettier 12.4.0 · Pack de langue FR. Recommandations partagées : `.vscode/extensions.json`.

### Extensions PHP vérifiées
pdo_mysql, mbstring, openssl, tokenizer, xml, ctype, fileinfo, curl, bcmath, intl, zip — toutes chargées.

## Appareil de test Android

Téléphone Android physique branché en **USB** (débogage USB activé). L'émulateur, son image système et l'AVD `CampusConnect_API35` créés pendant l'installation ont été **supprimés** le 2026-12-07 à la demande du porteur de projet (≈ 8,7 Go libérés) ; ils avaient permis de valider le lancement de l'application (voir INSTALLATION_REPORT).

| Élément | Valeur |
|---|---|
| Connexion | USB, `adb` du SDK (platform-tools 37.0.3) |
| Accès à l'API du PC | `adb reverse tcp:8000 tcp:8000` → `http://127.0.0.1:8000` sur le téléphone |
| Préparation du téléphone | Paramètres › À propos › appuyer 7 fois sur « Numéro de build » ; Options pour les développeurs › Débogage USB ; accepter l'empreinte RSA du PC |

## Variables d'environnement (utilisateur)

| Variable | Valeur |
|---|---|
| `JAVA_HOME` | `C:\Program Files\Android\Android Studio\jbr` |
| `ANDROID_HOME` / `ANDROID_SDK_ROOT` | `C:\Users\<utilisateur>\AppData\Local\Android\Sdk` |
| `Path` (tête) | `…\Sdk\platform-tools`, `…\Sdk\cmdline-tools\latest\bin` |

Variables **machine** non conformes (non modifiées, droits administrateur requis) : voir [KNOWN_ISSUES.md](KNOWN_ISSUES.md) A1–A2.

## Ports utilisés

| Port | Service | État au moment de l'audit |
|---|---|---|
| 3306 | MariaDB XAMPP | occupé (hors projet) |
| 3307 | MySQL 8.4 CAMPUS CONNECT | occupé par l'instance du projet |
| 8000 | API Laravel | libre → utilisé par `php artisan serve` |
| 5173 | Vite | libre → utilisé par `npm run dev` |
| 4173 | Vite preview | libre |

## Vérification à tout moment

```powershell
.\scripts\check-env.ps1     # outils, variables, ports, téléphone USB
.\scripts\check-deps.ps1    # dépendances des applications
.\scripts\check-mysql.ps1   # base de données
cd mobile; flutter doctor -v
```
