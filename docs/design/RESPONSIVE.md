# RESPONSIVE — formats, breakpoints et séparation Mobile natif / Web

> Principe absolu : **l'application Flutter et le Web responsive sont deux produits distincts.** Les maquettes `Mobile/…` (page 01) ne servent jamais à construire le Web Mobile, et les maquettes `Web/…/mobile-web` ne servent jamais à construire Flutter.

---

## 1. Matrice des formats maquettés

| Fiches | Mobile natif 390 × 844 | Web Desktop 1440 × 900 | Web Tablette 768 × 1024 | Web Mobile 390 × 844 |
|---|---|---|---|---|
| ACC-01 | ● | — (sans objet) | — | — |
| ACC-02 → ACC-15 | ● | ● | ○ **non maquetté** | ○ **non maquetté** |
| PUB-01 → PUB-06 | — (pas de site public dans l'application) | ● | ● | ● |
| Navigation (shells) | ● 4 profils | ● 11 profils (développée et compacte) | ○ | ○ |

## 2. Exigences du cahier des charges (§12.4)

- Gabarits Mobile : **360 et 390 dp**. Tablette : **768 dp**. Web : **1280 et 1440 px**, avec un test à **1024 px**, et réagencement jusqu'à **320 CSS px** pour les pages Web compatibles.
- « Ces tailles servent à concevoir et tester, non à imposer une largeur fixe. »
- Les tableaux Web deviennent des listes (ou ont un défilement explicite) sur petit écran.
- Lecture à 200 % sur le Web, et respect de la taille de texte du système sur Mobile.

## 3. Écarts constatés (E5)

| # | Constat | Impact | Proposition, à valider |
|---|---|---|---|
| R1 | Mobile natif maquetté en **390 seulement** (pas de 360) | Le rendu sur petits Android est à garantir | Layout Flutter fluide en largeur (contenu de 342 px dans 390, soit 24 de marge). À 360, le contenu passe à 312 px avec la même marge. Vérification visuelle à faire sans modifier la composition. |
| R2 | Web authentifié (ACC) maquetté en **1440 seulement** | 1280, 1024, tablette et mobile Web non définis | Voir la proposition du §4. **À valider avant tout développement Web.** |
| R3 | Sidebar compacte de 80 px maquettée, mais **sans règle de bascule** | — | Proposition : compacte en dessous de 1280 px, ou au choix de l'utilisateur (le chevron est présent dans les maquettes) |
| R4 | Site public : 3 formats maquettés | Conforme | Breakpoints : 390 (mobile-web), 768 (tablette), 1440 (desktop). Valeurs intermédiaires interpolées et test à 1024 et à 320 px. |
| R5 | Tablette **native** (Flutter sur iPad ou tablette Android) non maquettée | — | Par défaut, mise en page Mobile centrée ou étirée. À arbitrer. |

## 4. Proposition de breakpoints Web (non implémentée, à valider)

| Nom | Plage | Site public (PUB) | Web authentifié (ACC et shells) |
|---|---|---|---|
| `xs` | 320 à 479 | Maquette **Mobile Web 390** | Pas de maquette : contenu en une colonne, sidebar remplacée par un menu tiroir. **À valider.** |
| `sm` | 480 à 767 | Mobile Web 390 étirée | Idem |
| `md` | 768 à 1023 | Maquette **Tablette 768** | Pas de maquette : sidebar compacte de 80 px. **À valider.** |
| `lg` | 1024 à 1279 | Interpolation Tablette ou Desktop (à tester à 1024) | Sidebar compacte de 80 px, topbar compacte de 1360 de large (maquette existante) |
| `xl` | ≥ 1280 | Maquette **Desktop 1440** | Sidebar développée de 264 px et topbar développée (maquettes existantes) |

Pour les écrans ACC Web, on a :
- une carte centrée pour la connexion, la vérification, la récupération et le mot de passe (« Architectural Portal », carte de 440 px pour ACC-03) ;
- des espaces de travail (ACC-09 à ACC-13).

Ma recommandation est de **demander au designer une déclinaison 768 et 390 des gabarits ACC Web**. Sans elle, il faudra appliquer une règle de reflow générique, ce qui revient à inventer une composition. La consigne « ne pas modifier les compositions sans autorisation » l'interdit.

## 5. Règles techniques prévues

| Sujet | Flutter (Mobile natif) | Web |
|---|---|---|
| Unités | dp logiques ; `MediaQuery.textScaler` respecté | `rem` pour la typographie, `px` pour les bordures ; zoom à 200 % sans perte de contenu |
| Zones sûres | `SafeArea` (encoche, barre gestuelle) ; la Bottom Bar de 94 px inclut la zone sûre maquettée | — |
| Cibles tactiles | ≥ 48 dp (Android), 44 pt (iOS) | ≥ 24 × 24 CSS px, objectif 44 px pour les actions principales |
| Images | Photos en WebP ou JPEG à 2× et 3× ; illustrations en SVG (`flutter_svg`) | `srcset` et `sizes` ; SVG inline ou `<img>` ; chargement différé (`loading="lazy"`) sous la ligne de flottaison |
| Orientation | Portrait (paysage à confirmer) | — |
| Tests visuels | 360, 390 et 430 dp | 320, 390, 768, 1024, 1280 et 1440 px |
