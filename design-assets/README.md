# design-assets — ressources graphiques exportées de Figma

Source : fichier Figma `CAMPUS CONNECT — NEXUS 2027` (`6YRdCtpzPhi7XmUYB31a4x`), export MCP du 2026-12-07.
Ces fichiers sont des **ressources** (logo, illustrations, photos). Ce ne sont **pas** des interfaces : aucun écran ne doit être remplacé par une image.

## Contenu

| Dossier / fichier | Nœud Figma | Usage | Canal |
|---|---|---|---|
| `brand/logo-horizontal.png` | `1:38` Brand / Logo horizontal | Aperçu PNG à 1×, référence visuelle | Commun |
| `brand/logo-horizontal-part1.svg` | `1:38` | Symbole « C » bleu et orange | Commun |
| `brand/logo-horizontal-part2.svg` | `1:38` | Mot « CAMPUS » | Commun |
| `brand/logo-horizontal-part3.svg` | `1:38` | Mot « CONNECT » | Commun |
| `brand/monogramme.png` et `monogramme-part1.svg`, `monogramme-part2.svg` | `1:42` Brand / Monogramme | Icône, avatar d'application ; deux formes (bleue et orange) | Commun |
| `illustrations/acc-03-sceau-securite.svg` | `50:870` | Sceau de sécurité (ACC-03, ACC-05) | Commun |
| `illustrations/acc-04-enveloppe-recuperation.svg` | `58:1137` | Confirmation neutre de récupération (ACC-04) | Commun |
| `illustrations/acc-06-controle-interrompu.svg` | `79:2684` | État error (ACC-06) | Commun |
| `illustrations/acc-06-continuite-web.svg` | `79:2730` | État web-only (ACC-06, ACC-14) | Commun |
| `illustrations/acc-06-aucun-espace.svg` | `79:2789` | État empty (ACC-06, ACC-14) | Commun |
| `illustrations/acc-07-depot-piece.svg` | `93:3644` | Dépôt de justificatif (ACC-07) | Commun |
| `illustrations/acc-07-dossier-transmis.svg` | `93:3678` | Dossier transmis (ACC-07) | Commun |
| `photos/acc-06-espaces/{student,teacher,admin,central,company}.jpg` | `74:2654` | Cartes de contexte ACC-06. **Portraits fictifs**, sans partenariat ni utilisateur réel. | Commun |
| `photos/pub-01-living-campus/living-campus-{decouvrir,apprendre,partager,construire}.png` | `54681:5981` à `5984` | PUB-01, scènes « Living Campus » (**images générées**) | Web public |
| `photos/pub-01-living-campus/campus-chapters-administration.png` | `54702:13953` | PUB-01, Campus Chapters (image générée) | Web public |
| `photos/pub-01-living-campus/digital-experience-{campus,portrait-faq}.png` | `54712:14117`, `14118` | PUB-01, sections expérience et FAQ | Web public |
| `photos/pub-01-living-campus/human-stories-portrait-{1..4}.png` | `54716:14531` à `14534` | PUB-01, Human Stories (⚠️ à vérifier, voir l'écart E6) | Web public |
| `reference/*.png` | Divers | **Planches de référence uniquement** (comparaison visuelle). Ne jamais les intégrer dans l'interface. | — |

## Précautions avant intégration

1. **SVG d'illustrations :** l'export Figma ajoute un `<rect fill="#F5F5F5">` de fond et, pour certaines illustrations, le tracé de la section parente, hors du cadre visible. Avant utilisation, il faut retirer ces éléments **sans toucher au dessin** (avec SVGO et une vérification visuelle).
2. **Logo :** le SVG est livré en trois parties (symbole et deux mots). Il faudra assembler un `logo-horizontal.svg` unique selon les positions du composant `1:38` (336 × 115), puis comparer avec `logo-horizontal.png`.
3. **Photos PUB-01 :** ce sont des PNG lourds (1,4 à 2,2 Mo). Il faudra les convertir en WebP ou AVIF à plusieurs résolutions pour le Web.
4. **Non exportés** (quota MCP Starter atteint) :
   - icônes de navigation nommées (Web et Mobile) ;
   - badges App Store et Google Play (« Avant publication », référence PNG seulement) ;
   - pictogrammes PUB-02, PUB-03 et PUB-05.

   Ils seront exportés au moment du développement des composants concernés.
