# DESIGN_SYSTEM — NEXUS 2027 (CAMPUS CONNECT)

> Ce document est extrait du fichier Figma (variables, styles et valeurs mesurées sur les nœuds).
> Les valeurs **ne doivent pas être modifiées** sans autorisation : elles constituent la direction artistique approuvée (« Identité approuvée », page `00 — NEXUS · Fondations`).
> Chaque écart avec le cahier des charges est signalé par ⚠️.

---

## 1. Variables Figma (source de vérité)

La collection est `NEXUS / Foundations`. Elle compte un seul mode (`Light`) et 8 variables COLOR.

| Variable Figma | Valeur | Nom de token proposé | Rôle observé |
|---|---|---|---|
| `Brand/Cobalt` | `#2563EB` | `color.brand.cobalt` | Actions principales, éléments actifs, liens. Couleur la plus utilisée (13 024 nœuds). |
| `Brand/Solar` | `#F59E0B` | `color.brand.solar` | Accent, échéances, seconde couleur du logo |
| `Surface/Porcelain` | `#F5F7FB` | `color.surface.porcelain` | Fond d'application |
| `Surface/White` | `#FFFFFF` | `color.surface.white` | Cartes, panneaux, en-têtes |
| `Surface/Blue Soft` | `#EAF1FF` | `color.surface.blueSoft` | Fond de l'élément de navigation actif, zones d'information |
| `Text/Primary` | `#172033` | `color.text.primary` | Texte principal (nommé « Graphite » sur la planche) |
| `Text/Secondary` | `#647084` | `color.text.secondary` | Texte secondaire, légendes |
| `Border/Subtle` | `#DDE5EF` | `color.border.subtle` | Séparateurs, contours de cartes et de champs |

La correspondance avec le cahier des charges (§12.1) est bonne : `#2563EB`, `#F59E0B`, `#F5F7FB` et `#172033` sont identiques.

⚠️ Le **bleu universitaire `#123C70`** n'est pas une variable. Il est pourtant utilisé dans les maquettes : 184 occurrences, plus des déclinaisons à 7 %, 10 % et 65 % d'opacité. Il faudra l'ajouter aux tokens sous le nom `color.brand.university`, après confirmation de son rôle.

## 2. Couleurs complémentaires mesurées (hors variables)

Ces valeurs apparaissent en dur dans les maquettes. Il faut les reprendre **à l'identique** comme tokens sémantiques, et non les réinterpréter.

| Famille | Valeurs observées (nombre d'occurrences) | Usage probable |
|---|---|---|
| Bleu institutionnel | `#123C70` (184), `#172B44` (464), `#52657B` (522), `#8B9BB0` (156), `#9CAABD` | Titres institutionnels, texte tertiaire, icônes neutres |
| Bleu (interaction) | `#1D4FB9` (90), `#1D4ED8` (74), `#DCE8FF` (130), `#E8EFFF`, `#F0F5FF`, `#B8CDFA`, `#6691F4` | Survol et appui, fonds teintés, focus |
| Solar (accent) | `#C78109` (90), `#FFF4DD`, `#FFF3DC`, `#FFF3DB`, `#FFF5E3`, `#FFF7ED`, `#854D0E` (60), `#92400E` (32) | Texte sombre sur fond orange, avertissements, échéances |
| Erreur | `#B42318` (256), `#9B2118` (42), `#FFF1F2`, `#FFF5F5`, `#FFF0EF`, `#FDEBEC`, `#E6B4B4` | Erreurs de champ, refus, danger |
| Succès | `#166534` (54), `#17643A` (42), `#087443`, `#E9F7EE`, `#EAF7EE`, `#EAF8EF`, `#F0FDF4` | Confirmation serveur, statut actif |
| Neutres | `#000000` (1 572, en grande partie dans des vecteurs), `#101010`, `#1D1B20`, `#E2E8F0`, `#CBD5E1`, `#475569` | Icônes, ombres |
| Décoratifs (illustrations) | `#35C8F4`, `#44D879`, `#FFCE33`, `#F34B59` (29 chacun) | Pastilles d'illustration ou badges des magasins, **pas des couleurs d'interface** |

Règle du cahier (§12.4) : le vert et le rouge sont **réservés aux états** et toujours accompagnés d'un libellé texte. Un statut ne doit jamais être exprimé par la couleur seule.

## 3. Typographie

### 3.1 Familles

| Rôle | Famille | Graisse |
|---|---|---|
| Display, titres | **Sora** | Bold |
| Texte, libellés, légendes | **Plus Jakarta Sans** | Regular, Medium, Bold |

⚠️ **Écart E1** : le cahier prévoit « Inter ou Poppins ». Figma utilise Sora et Plus Jakarta Sans, marquées « identité approuvée ». Il faut une confirmation écrite avant l'intégration. Les deux familles sont sous licence OFL (Google Fonts) et doivent être **embarquées** dans l'application : assets Flutter et fichiers `woff2` côté Web, sans CDN externe.

### 3.2 Styles de texte déclarés

| Style Figma | Police | Taille | Interligne | Espacement |
|---|---|---|---|---|
| `Nexus / Display / Sora` | Sora Bold | 44 | Auto | 0 % |
| `Nexus / Heading / Sora` | Sora Bold | 28 | Auto | 0 % |
| `Nexus / Body / Plus Jakarta Sans` | Plus Jakarta Sans Regular | 16 | Auto | 0 % |
| `Nexus / Label / Plus Jakarta Sans` | Plus Jakarta Sans Medium | 14 | Auto | 0 % |
| `Nexus / Caption / Plus Jakarta Sans` | Plus Jakarta Sans Regular | 12 | Auto | 0 % |

### 3.3 Tailles réellement utilisées

Les 5 styles déclarés sont **peu appliqués** : la plupart des textes ont des tailles locales. Voici les usages les plus fréquents, en nombre de nœuds texte.

| Police | Tailles observées (fréquence décroissante) |
|---|---|
| Plus Jakarta Sans Bold | 13 (2 811), 12 (1 513), 14 (1 021), 11 (1 003), 16 (607), 15 (551), 18 (277), 10, 17, 20, 23, 12,5, 19, 29, 13,5, 11,5, 22, 10,5, 9 |
| Plus Jakarta Sans Medium | 12 (1 551), 13 (1 065), 14 (666), 11 (570), 15 (267), 10,5 (264), 11,5 (214), 12,5 (145), 16, 17, 10, 19 |
| Plus Jakarta Sans Regular | 14 (261), 17 (154), 13 (105), 11, 15, 12, 10 |
| Sora Bold | 23 (331), 62 (308), 28 (165), 25 (147), 30 (137), 24 (127), 18 (125), 26 (123), 29 (122), 32 (116), 20 (116), 15, 21, 19, 22, 34, 31, 16, 17, 39, 33 |

**Recommandation d'implémentation :**
- Reproduire les tailles **par écran**, telles que mesurées via `get_design_context` au moment du développement de chaque fiche.
- Ne pas les arrondir à une échelle théorique : ce serait modifier la maquette.
- ⚠️ **Écart E4** : beaucoup de textes ont une taille inférieure à 14 px, alors que le cahier demande un corps de 16 et des libellés de 14. Il faut arbitrer (accepter tel quel, ou demander une révision au designer).
- Les tailles doivent respecter le réglage de taille du système : `textScaler` en Flutter, unités `rem` et zoom à 200 % sur le Web.

## 4. Rayons, ombres, espacements

### Rayons (`cornerRadius`, valeurs > 0)

| Valeur | Occurrences | Interprétation |
|---|---|---|
| 8 | 1 398 | Champs, boutons, petites cartes (cahier : 8 à 12) |
| 12 | 1 142 | Cartes, panneaux |
| 16 | 834 | Grandes cartes, overlays, feuilles du bas |
| 2, 3, 1 | 820, 769, 583 | Détails d'icônes et d'illustrations (pas des tokens d'interface) |
| 10, 9, 7, 14, 11, 13, 6, 20, 24, 27, 17, 22, 4, 25 | < 610 | Cas particuliers, souvent dans les illustrations |

Tokens proposés : `radius.sm = 8`, `radius.md = 12`, `radius.lg = 16`, `radius.xl = 24`, `radius.pill = 999`.

### Ombres (`DROP_SHADOW`)

| Token proposé | Valeur | Occurrences |
|---|---|---|
| `shadow.xs` | 0 3 12 `#172B47` à 5 % | 96 |
| `shadow.xs-strong` | 0 3 12 `#172B47` à 10 % | 22 |
| `shadow.md` | 0 7 30 `#1A3054` à 7 % | 64 |
| `shadow.md-soft` | 0 8 32 `#172133` à 4 % | 63 |
| `shadow.lg` | 0 10 28 `#172645` à 8 % | 57 |
| `shadow.overlay` | 0 8 28 `#0F1729` à 22 % | 8 |

Ces ombres sont très discrètes, ce qui est conforme au cahier (§12.4).

### Espacements

L'échelle du cahier est 4 / 8 / 12 / 16 / 24 / 32. Les mises en page utilisent surtout des positions absolues : 652 auto-layouts sur 650 environ ont un `itemSpacing` de 0, c'est-à-dire des positions fixes. **Les espacements doivent donc être mesurés écran par écran.** Marges observées :
- Mobile : 24 px (390 − 342 = 48, soit 24 de chaque côté pour les composants de 342 px de large) ;
- Web : marges internes de 24 px.

## 5. Gabarits observés

| Canal | Frame | Zones |
|---|---|---|
| Mobile natif | 390 × 844 | App Bar de 154 px avec zone de statut, Bottom Bar de 94 px (zone sûre comprise), largeur de contenu de 342 px, feuilles du bas de 390 px de large |
| Web authentifié | 1440 × 900 | Sidebar de 264 px (développée) ou 80 px (compacte), Topbar de 76 px de haut (1176 ou 1360 de large), overlays de 560 px de large |
| Web public | 1440 / 768 / 390 | En-tête public de 88 px de haut (Desktop) |

⚠️ La Topbar mesure 76 px, alors que le cahier recommande 56 à 64 px. La sidebar de 264 px est conforme (240 à 264).

## 6. Iconographie

- Icônes de type pictogramme au trait (« outline »), de 20 à 24 px, en `#172033` ou `#647084`, et en Cobalt lorsqu'elles sont actives. Voir `design-assets/reference/nav-web-sidebar-etudiant.png`.
- Elles sont dessinées en vecteurs dans le fichier. **Aucune bibliothèque d'icônes nommée n'est référencée.** Avant le développement, il faut identifier la bibliothèque d'origine (proche de Lucide ou Tabler) ou exporter chaque icône en SVG. Cet export n'a pas pu être fait, car le quota MCP est atteint.

## 7. Mouvement

Les durées et courbes viennent des transitions du prototype. Le détail figure dans [INTERACTIONS.md](INTERACTIONS.md).

| Token proposé | Valeur |
|---|---|
| `motion.fast` | 150 ms ease-out (fondu enchaîné, le plus fréquent) |
| `motion.base` | 180 à 220 ms ease-out |
| `motion.emphasis` | 280 à 450 ms ease-in-out (Smart Animate) |
| `motion.signature` | 580 à 680 ms (Nexus Fold Reveal, splash S12) |

Il faut respecter la préférence « réduire les animations » : `MediaQuery.disableAnimations` en Flutter, `prefers-reduced-motion` sur le Web. Une animation ne doit jamais être le seul moyen d'exprimer un statut.

## 8. Mise en œuvre prévue des tokens (après validation)

Les tokens seront écrits **une seule fois** dans un fichier source neutre, puis générés pour chaque client. Cela garantit que les valeurs restent identiques entre Mobile et Web sans mélanger les maquettes.
- **Source :** `design-tokens/tokens.json`.
- **Flutter :** `ThemeExtension` (couleurs, rayons, ombres, mouvement) et `TextTheme` à partir de Sora et Plus Jakarta Sans.
- **Web :** propriétés CSS personnalisées (`--color-brand-cobalt`, etc.), utilisées par le front choisi en D01.
