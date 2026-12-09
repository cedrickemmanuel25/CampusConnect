# CAMPUS CONNECT — NEXUS 2027

Plateforme multi-espaces composée de trois applications indépendantes qui partagent une même API Laravel et les mêmes données métier.

| Dossier | Rôle | Stack | URL locale |
|---|---|---|---|
| `backend/` | API REST `/api/v1`, authentification Sanctum | Laravel 13 · PHP 8.4 · MySQL 8.4 | http://localhost:8000 |
| `frontend-web/` | Application Web | React 19 · TypeScript · Vite 8 · React Router | http://localhost:5173 |
| `mobile/` | Application mobile Android / iOS | Flutter 3.47 · Riverpod · go_router · Dio | téléphone USB → `127.0.0.1:8000` (adb reverse) |
| `design-tokens/` | Source unique des tokens NEXUS | JSON → CSS / TS / Dart | — |
| `design-assets/` | Logos, illustrations, photos, références Figma | — | — |
| `docs/design/` | Analyse des maquettes Figma (phase 1) | — | — |
| `docs/setup/` | Environnement, installation, configuration (phase 2) | — | — |
| `scripts/` | Scripts PowerShell de développement Windows | — | — |

Le cahier des charges est le fichier `CAMPUS_CONNECT_Cahier_des_charges_canaux_maquettes.pdf`.

## Démarrage rapide (Windows)

```powershell
.\scripts\check-env.ps1      # outils, variables, ports
.\scripts\check-deps.ps1     # dépendances des 3 applications (-Install pour les installer)
.\scripts\start-dev.ps1      # MySQL + API + Web  (-Mobile : téléphone Android en USB + Flutter)
```

Arrêt : fermer les fenêtres ouvertes, puis `.\scripts\mysql-start.ps1 -Stop`.

Si PowerShell refuse les scripts : `powershell -ExecutionPolicy Bypass -File .\scripts\start-dev.ps1`.

## Documentation

- Installation et environnement : [docs/setup/INSTALLATION.md](docs/setup/INSTALLATION.md), [docs/setup/ENVIRONMENT.md](docs/setup/ENVIRONMENT.md)
- Commandes quotidiennes : [docs/setup/DEVELOPMENT_COMMANDS.md](docs/setup/DEVELOPMENT_COMMANDS.md)
- Architecture : [docs/setup/ARCHITECTURE.md](docs/setup/ARCHITECTURE.md)
- Problèmes connus : [docs/setup/KNOWN_ISSUES.md](docs/setup/KNOWN_ISSUES.md)
- Design system NEXUS : [docs/design/DESIGN_SYSTEM.md](docs/design/DESIGN_SYSTEM.md)

## État

Phase 2 (installation et initialisation) : socle technique en place, **aucun écran fonctionnel ni table métier**. Le développement fonctionnel attend la validation du porteur de projet.
