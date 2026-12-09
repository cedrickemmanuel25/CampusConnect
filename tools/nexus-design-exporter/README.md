# NEXUS Design Exporter — plugin Figma local

Exporte en une archive ZIP tout ce qu'il faut pour reproduire les maquettes de
**CAMPUS CONNECT — NEXUS 2027** dans Flutter et le Web, sans dépendre du quota MCP Figma.

- **Gratuit et local** : plugin de développement, aucune publication, aucun accès réseau (`networkAccess: none`).
- **Lecture seule** : le code n'appelle que des lectures et des exports (`exportAsync`, `getBytesAsync`, `get*Async`) ; aucun setter, aucune création, aucune suppression.
- API officielle : Plugin API Figma, export `JSON_REST_V1`, propriétés de prototype (`reactions`, `flowStartingPoints`, superpositions, défilement), API Motion si disponible.

## Ce que contient l'archive

| Demande | Fichier(s) |
|---|---|
| Maquettes et états | `pages/NN-page/rest/*.json` (arbre complet) + `pages/NN-page/screens/**.png` (un rendu par écran ou état) + `index/screens.json` |
| Prototypes cliquables, interactions, destinations | `prototype/reactions.json` (déclencheurs, actions, conditions, variables) et `prototype/graph.json` (source → destination, type de navigation) |
| Animations et transitions | transitions dans `prototype/graph.json` (type, durée, courbe, direction, Smart Animate) ; `motion/node-animations.json` ; styles d'animation dans `tokens/styles.json` |
| Fenêtres modales | `prototype/frames.json` (`isOverlayDestination`, position, fond, fermeture au clic extérieur) + liens `OVERLAY` du graphe |
| Composants et variantes | `components/component-sets.json`, `components.json`, `instances.json` (propriétés, surcharges) + `components/png/**` |
| Variables graphiques | `tokens/variables.json` (collections, modes, valeurs, alias, portées, codeSyntax) et `tokens/styles.json` |
| Images, icônes, illustrations | `assets/images/*` (sources) + `assets/images-usage.json` ; `assets/svg/*` + `assets/svg-index.json` |
| Positionnement et dimensions | `JSON_REST_V1` (bounding boxes, contraintes, auto-layout, padding, espacements) + `index/nodes.json` (index plat) |

Limites connues de l'API (rien n'est inventé) :
- les vidéos ne sont pas exportées ;
- les composants de bibliothèques distantes non chargés sont signalés dans `manifest.json` ;
- le comportement exact d'un Smart Animate (interpolation calquée sur les noms de calques) se déduit en comparant les deux états exportés.

## Compiler

```powershell
cd tools\nexus-design-exporter
npm install        # une seule fois (typescript, esbuild, @figma/plugin-typings, fflate — licences libres)
npm run build      # produit dist\code.js et dist\ui.html
```

## Lancer dans Figma Desktop

1. Ouvrir **Figma Desktop** (l'import de plugin local n'existe pas dans le navigateur) et ouvrir le fichier *CAMPUS CONNECT — NEXUS 2027*.
2. Menu **Plugins › Development › Import plugin from manifest…** puis choisir
   `C:\Users\yaoce\Downloads\Campus Connect\tools\nexus-design-exporter\manifest.json`. À faire une seule fois.
3. Lancer **Plugins › Development › NEXUS Design Exporter**.
4. Garder toutes les pages cochées, puis cliquer **Exporter en ZIP**. La progression s'affiche ; l'export complet (rendus 2×) peut prendre plusieurs minutes.
5. À la fin, Figma propose d'enregistrer l'archive : choisir le dossier `Campus Connect\figma-export\`.
6. Décompresser : `.\scripts\figma-export-unpack.ps1`.

Conseils :
- si Figma manque de mémoire, exporter **page par page** (cocher une seule page à la fois) ou passer les rendus à 1× ;
- après une modification de `src/`, relancer `npm run build` puis le plugin ; il n'est pas nécessaire de le réimporter.
