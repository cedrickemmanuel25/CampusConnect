# IMPLEMENTATION_PLAN — préparation du développement (aucun code écrit)

> **Statut : en attente de validation.** Conformément à la consigne, aucun développement ne commencera avant ta validation explicite.
> Ce plan respecte les règles suivantes :
> - maquettes validées respectées à l'identique ;
> - Mobile Flutter et Web non mélangés ;
> - socle commun Laravel et MySQL ;
> - composants réutilisables ;
> - aucune capture utilisée comme interface ;
> - aucun écran non prévu ou non validé.

---

## 1. Décisions à prendre avant de coder

| # | Décision | Options | Recommandation | Bloque |
|---|---|---|---|---|
| **D01** | **Front Web** : le cahier laisse ouvert « React / TypeScript ou Laravel Blade » (§2, §11.1, §25.1). | **A.** React + TypeScript (SPA ou Inertia), consommant l'API `/api/v1`. **B.** Laravel Blade (+ Alpine.js ou Livewire) en rendu serveur. | **A (React/TS).** Les maquettes Web sont très interactives : 1 028 changements de variante, 337 overlays, scroll cinématique, explorateurs, formulaires multi-états. De plus, Flutter et le Web consommeraient la même API. Le choix B reste viable pour le site public (SEO) si l'on veut limiter la pile. | Tout le Web |
| V1 | **Validation des maquettes** : seuls l'identité et ACC-02 Mobile (composition) sont marqués validés. | Valider fiche par fiche, ou valider en bloc le socle ACC et PUB | Valider par lot (§3) | Tous les écrans |
| V2 | **Typographie** : Sora + Plus Jakarta Sans (Figma) contre Inter ou Poppins (cahier) | Confirmer Figma, ou demander une révision | Confirmer Figma (identité marquée « approuvée ») | Tokens |
| V3 | **Bleu universitaire `#123C70`** absent des variables | Ajouter un token `brand.university` | Ajouter, avec l'usage observé | Tokens |
| V4 | **4ᵉ onglet étudiant mobile** en lot P (Communauté désactivée) | Résultats, Communauté masqué, ou autre | À arbitrer avec le porteur | Shell étudiant |
| V5 | **Responsive du Web authentifié** (pas de maquette 768 ni 390) | Le designer livre les gabarits, ou une règle générique est validée | Demander les gabarits au designer | Web ACC sous 1280 px |
| V6 | **États manquants** : chargement (ACC-09 à 13, PUB-03), liste vide (ACC-12) | Le designer les complète, ou règle générique de squelette | Règle générique à valider visuellement | Ces fiches |
| V7 | **PUB-01** : images générées « Human Stories » et badges « Avant publication » | Conformité avec la règle « aucun témoignage inventé » | Faire vérifier par le porteur | PUB-01 |
| D05 | **MFA et politique de mot de passe** (prototype : code e-mail de 6 chiffres, 12 caractères minimum) | — | Arbitrage sécurité | ACC-03, ACC-05 (back) |
| V8 | **Préfixe des routes Flutter ACC** (`/m/connexion` ou `/connexion`) | — | `/m/…` pour tout le natif, par cohérence avec le §25.5 | Router Flutter |

## 2. Architecture cible (rappel du cahier §11)

```
campus-connect/
├── backend/            Laravel (monolithe modulaire) · API REST /api/v1 · Sanctum
│                       (jeton natif + session Web) · MySQL InnoDB multi-établissement
├── mobile/             Flutter (une seule app Android/iOS) · go_router · 4 shells de rôle
│   └── lib/ui/         composants Nexus (voir COMPONENTS §2.1)
├── web/                Front Web selon D01 (site public + portails authentifiés)
│   └── components/     composants Nexus Web (voir COMPONENTS §2.2)
├── design-tokens/      tokens.json → génération Flutter (ThemeExtension) + CSS variables
├── design-assets/      ressources exportées de Figma (déjà présent)
└── docs/design/        cette documentation
```

- **Socle commun : backend Laravel et MySQL.** Les règles de gestion, les autorisations et le contexte sont résolus côté serveur. Les deux clients consomment les mêmes services.
- Aucune logique métier n'est dupliquée dans les clients. Aucune note officielle n'est recalculée côté client (§12.4).

## 3. Lots de développement proposés (après validation)

Chaque lot ne démarre qu'après la validation des fiches concernées. Pour chaque écran, l'ordre est toujours le même :
1. `get_design_context` sur le nœud Figma de l'écran (voir les ID dans FIGMA_INVENTORY) ;
2. réutilisation des composants existants ;
3. vérification visuelle par comparaison avec la capture Figma.

### Lot 0 — Fondations (aucun écran)
1. Créer le dépôt et la structure (backend, mobile, web, tokens).
2. Écrire `design-tokens/tokens.json` à partir de DESIGN_SYSTEM, après les validations V2 et V3. Générer le thème Flutter et les variables CSS.
3. Embarquer les polices Sora et Plus Jakarta Sans (OFL).
4. Intégrer les ressources de `design-assets/` (SVG nettoyés, photos optimisées).
5. Backend : authentification Sanctum, multi-établissement, modèle des habilitations et du contexte (base d'ACC-02, 03, 06 et 14).

### Lot 1 — Composants partagés
Catalogue de COMPONENTS §2, **séparément** pour Flutter et pour le Web :
- boutons, champs, OTP, interrupteurs, lignes de liste, bandeau hors ligne ;
- fenêtres interactives (feuille du bas sur Mobile, boîte de dialogue sur le Web) ;
- illustrations d'état ;
- navbars : App Bar et Bottom Bar Mobile, Sidebar et Topbar Web, en-tête public ;
- footer public.

Chaque composant est validé contre son nœud Figma.

### Lot 2 — Socle d'accès (ACC-01 → ACC-08)
- **Mobile :** ACC-01, ACC-02 (le seul validé aujourd'hui), ACC-03 à ACC-08.
- **Web :** ACC-02 à ACC-08.
- **Backend :**
  - `/auth/login`, `/auth/mfa`, `/auth/password/forgot|reset` ;
  - `/me/contexts` ;
  - `/enrolments` (rattachement et suivi).

### Lot 3 — Compte et assistance (ACC-09 → ACC-15)
- **Mobile et Web :** profil, sessions, centre d'aide, tickets, notifications, accès indisponible, maintenance.
- **Backend :** profil, sessions et révocation, articles d'aide, tickets, notifications et préférences, statut de service.

### Lot 4 — Shells de navigation
- 4 shells Flutter.
- 11 shells Web (sidebar développée ou compacte, topbar, menu du compte), **sans contenu métier**. La zone de contenu reste un emplacement neutre tant que les écrans métier ne sont pas maquettés. Aucun tableau de bord ne sera inventé.

### Lot 5 — Site public (PUB-01 → PUB-06)
- Desktop, Tablette et Mobile Web à partir de leurs maquettes respectives.
- Backend : projection publique des établissements (PUB-03), formulaire de contact avec anti-abus (PUB-04), FAQ (PUB-05).

### Hors périmètre actuel (pas de maquettes)
- Toutes les fiches ETU, MEN, ENS, MPE, PED, MAD, ADM, CEN et OPS, soit 130 fiches.
- PUB-07 (lot E).

Ces écrans **ne seront pas créés** avant leur conception et leur validation dans Figma.

## 4. Contrôle qualité prévu

| Contrôle | Outil |
|---|---|
| Conformité visuelle à la maquette | Capture Figma (`get_screenshot`) contre capture de l'application, à 390 (Flutter) et aux breakpoints maquettés (Web) |
| Tokens | Aucun code couleur ou taille en dur (lint) |
| Accessibilité | Flutter : `Semantics`, guideline tests. Web : axe-core, navigation clavier, zoom 200 %. Contraste WCAG 2.2 AA. |
| États | Chaque écran couvre les états maquettés (INTERACTIONS §4) |
| Séparation des canaux | Aucun import de maquette, composant ou asset Mobile dans le Web, et inversement (hors tokens et ressources partagées) |
| API | Tests Laravel (Feature) pour chaque endpoint ; isolation par établissement |

## 5. Contrainte d'outillage : quota Figma MCP

Le compte Figma connecté est sur le **plan Starter**, siège *View*. Son quota mensuel d'appels MCP a été **atteint** en fin d'analyse.

Pendant le développement, il faut appeler `get_design_context` et `get_screenshot` pour **chaque écran** (plus de 600 frames). Il faudra donc, au choix :
- **un plan Figma Professional** avec un siège Dev ou Full, qui lève la limite mensuelle ;
- ou accepter de travailler par petites tranches d'une fiche par cycle de quota, ce qui est très lent.

Sans cela, la règle « respecter scrupuleusement les maquettes » ne peut pas être garantie écran par écran.
