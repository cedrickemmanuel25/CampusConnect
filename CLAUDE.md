# CAMPUS CONNECT — règles pour les agents

## Sources de vérité
1. **Maquettes Figma validées** (fichier `6YRdCtpzPhi7XmUYB31a4x`), analysées dans `docs/design/`.
2. **Cahier des charges** : `CAMPUS_CONNECT_Cahier_des_charges_canaux_maquettes.pdf`. Ne jamais le modifier.
3. **Tokens** : `design-tokens/tokens.json` (chaque valeur porte son statut : figma-variable, figma-style, observed, cahier, proposed).

En cas de contradiction entre Figma et le cahier, ne pas trancher en silence : la consigner dans `$meta.openDecisions` / `docs/setup/KNOWN_ISSUES.md` et demander.

## Règles impératives
- Respecter exactement les maquettes validées. Ne jamais mélanger maquettes Flutter et maquettes Web.
- Ne jamais utiliser une capture Figma comme élément d'interface (les captures de `design-assets/reference/` servent uniquement de référence visuelle).
- Ne créer aucun écran, aucune fonctionnalité et aucune donnée métier non validés. Pas de données fictives.
- Ne pas modifier Figma. Quota MCP Figma (plan Starter) épuisé : ne pas l'utiliser sans accord.
- Ne supprimer aucune documentation existante.
- Ne commiter que sur demande explicite.

## Couleurs, typo, espacements
- Web : uniquement les variables CSS `--cc-*` (`frontend-web/src/styles/tokens.css`). ESLint signale les couleurs hexadécimales en dur.
- Flutter : `NexusColors`, `NexusTextStyles`, `NexusSpace`, etc. (`mobile/lib/core/theme/nexus_tokens.g.dart`) via `NexusTheme.light()`.
- Les fichiers générés ne s'éditent pas à la main : modifier `tokens.json` puis `.\scripts\generate-tokens.ps1`.
- Polices Sora + Plus Jakarta Sans embarquées localement (fontsource côté Web, TTF variables OFL côté Flutter).

## Environnement local (Windows)
| Service | Adresse |
|---|---|
| MySQL 8.4 dédié (instance utilisateur, pas de service) | 127.0.0.1:**3307**, bases `campus_connect_dev` / `campus_connect_test` |
| MariaDB XAMPP (autres projets, ne pas toucher) | 127.0.0.1:3306 |
| API Laravel | http://localhost:8000/api/v1 (santé : `/api/v1/health`) |
| Front Web Vite | http://localhost:5173 (toujours `localhost`, jamais `127.0.0.1`, pour les cookies Sanctum) |
| Téléphone Android (USB) → API | http://127.0.0.1:8000 via `adb reverse tcp:8000 tcp:8000` (fait par `start-mobile.ps1` ; cleartext autorisé en debug uniquement). Pas d'émulateur : supprimé le 2026-12-07 à la demande de l'utilisateur |

- Scripts PowerShell : encodage **UTF-8 avec BOM** (PowerShell 5.1), arguments mysql en forme longue (`--host=127.0.0.1 --port=3307`).
- Les scripts forcent `JAVA_HOME` = JBR d'Android Studio et l'adb du SDK (le PATH machine contient un JDK 17 inexistant et un vieil adb).
- Flutter : `flutter run --dart-define-from-file=env/dev.json` (`test.json`, `prod.json`).

## Architecture
- API versionnée `/api/v1`, contrôleurs dans `app/Http/Controllers/Api/V1`, réponses JSON y compris pour les erreurs.
- Auth (cahier §11.2) : cookie de session HTTP-only + CSRF pour le Web, jetons Sanctum révocables (stockage sécurisé) pour le mobile.
- Web : `services/http/client.ts` (axios, `withCredentials`, `withXSRFToken`), dossiers `components/ layouts/ pages/ services/ hooks/ types/`.
- Flutter : `lib/core/` (config, network, storage, theme), `lib/features/<module>/` pour les futurs modules, `lib/shared/`.
- Les écrans `DevStatus` (Web et Flutter) sont techniques ; ils seront retirés quand les vrais écrans validés arriveront.
