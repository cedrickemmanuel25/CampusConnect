# INTERACTIONS — prototypes, transitions, animations, overlays et états fonctionnels

> Les données ont été extraites des réactions de prototype Figma, soit 4 576 réactions au total.
> Les prototypes **simulent** les réponses du serveur (délais, erreurs). En production, chaque état sera piloté par la réponse réelle de l'API Laravel.

---

## 1. Synthèse des réactions de prototype

| Page | Déclencheurs | Actions | Transitions dominantes |
|---|---|---|---|
| 00 Fondations | 202 clics | 202 navigations | Smart Animate 250 ms ease-out |
| 01 Mobile | 978 clics, 52 délais (`AFTER_TIMEOUT`) | 845 navigations, 91 overlays, 28 changements de variante (`CHANGE_TO`), 32 fermetures, 23 retours, 9 échanges (`SWAP`), 2 URL | Fondu enchaîné 150 ms ease-out (416), fondu 180 ms (179), Smart Animate 220 ms (98), Smart Animate 180 ms (96), fondu 220 ms (79), fondu 200 ms (48) |
| 02 Web | 3 238 clics, 49 délais, **57 touches clavier** (`ON_KEY_DOWN`) | 1 694 navigations, 1 028 changements de variante, 337 overlays, **197 défilements vers une ancre** (`SCROLL_TO`), 75 fermetures, 8 échanges, 5 retours | Fondu 180 ms (1 215), fondu 150 ms (458), Smart Animate 200 ms (169), Smart Animate 180 ms (133), **Smart Animate 450 ms ease-in-out (128)**, Smart Animate 280 ms ease-in-out (76), fondu 160 ms (77) |

Lecture des chiffres :
- **Navigation entre états** : surtout des fondus de 150 à 220 ms en ease-out.
- **Smart Animate** : utilisé pour les changements à l'intérieur d'un même écran (focus, saisie, sélection d'une carte de contexte).
- **Changements de variante** : ils pilotent les composants interactifs (accordéons FAQ, explorateurs, formulaire PUB-04, recherche PUB-05, interrupteurs).
- **Défilements vers une ancre** : utilisés par les ancres du site public (« À propos », sections de PUB-01) et par le sommaire interne de PUB-06.
- **Touches clavier** (Web) : soumission par Entrée ou fermeture par Échap, à confirmer nœud par nœud. Il faudra de toute façon implémenter le comportement clavier standard (Tab, Entrée, Échap, flèches dans les onglets et accordéons).
- **Délais automatiques** : ils simulent les attentes du serveur et les animations (OTP, sceau, splash, confirmations).

## 2. Animations signatures

| Animation | Fiche | Images clés Figma | Durée et courbe | Notes |
|---|---|---|---|---|
| **Splash S12** | ACC-01 (Mobile) | 01 Impulsion → 02 Champ numérique → 03 Convergence → 04 Matérialisation → 05 Signature vectorielle → 06 Chargement phase B | Smart Animate de 230 à 580 ms (séquence linéaire), enchaînées par délais | Le chargement reste lié à la vérification réelle de session ; pas de durée artificielle bloquante |
| **Nexus Fold Reveal** | ACC-02 (Mobile) | motion-start → motion-reveal | **680 ms nominal** (« S12 → architecture → formulaire ») | Transition du splash vers le formulaire de connexion |
| **OTP progressif + Nexus Seal** | ACC-03 (Mobile et Web) | otp-wait-1/3/5, otp-ready-1/3/5 ; seal-pulse → seal-lock → seal-burst | Délais de 3 s et 5 s (hypothèses du prototype) | Saisie progressive dans les 6 cases, puis sceau de confirmation **après validation du serveur** |
| **Nexus Recovery** | ACC-04 | motion-01 → motion-02 | Smart Animate | Confirmation neutre, qui ne prouve ni l'existence du compte ni l'envoi du message |
| **Secure Reset** | ACC-05 | motion-01 → motion-02 | Smart Animate | Réutilise le sceau ; « réduction mouvement prévue » |
| **Confirmation animée** | ACC-07 | motion-submit | Smart Animate | Dossier transmis, sans approbation |
| **Cinematic Scroll** | PUB-01 | hero → hero-scene-1/2/3 | Smart Animate 450 ms ease-in-out (probable) | Scènes de hero enchaînées au défilement. Desktop seulement, ou aussi Tablette et Mobile ? À vérifier. |

**Règle :** une version sans animation est obligatoire quand l'utilisateur demande la réduction des mouvements. Dans ce cas, on passe directement à l'état final. Une animation ne bloque jamais une tâche.

## 3. Overlays (fenêtres interactives)

| Canal | Format | Fiches | Overlays |
|---|---|---|---|
| Mobile | Feuille du bas de 390 px de large, hauteur de 238 à 410 px | ACC-09 | Déconnexion, Abandon des modifications, Enregistrement, Erreur réseau, Photo de profil, Confirmation photo, Confirmation de correction, Confirmation préférences |
| | | ACC-10 | Révocation A et B, session courante (déconnexion locale), révocation globale, erreur distante, erreur avec purge locale, dernière session A et B |
| | | ACC-11 | Recherche, recherche publique, transfert vers ACC-12 (handoff) |
| | | ACC-12 | Catégorie, téléversement, abandon, choix d'envoi, confirmation de réponse, clôture (×4 contextes) |
| | | ACC-13 | Indisponible, permission, enregistré |
| | | ACC-15 | Résultat de simulation |
| Web | Boîte de dialogue de 560 px de large (238 à 410 px de haut) | ACC-10 à ACC-13, ACC-15 | Mêmes contenus que sur Mobile. ACC-09 Web utilise des **écrans complets** au lieu d'overlays (abandon, déconnexion, erreur, enregistrement). |
| Web public | Panneau de 340 à 342 px | PUB-01 à PUB-04 | Menus tablette et mobile-web ; panneaux de transition ; fiches de détail PUB-02 et PUB-03 |

Règles du cahier, applicables aux deux canaux :
- confirmation avec conséquence et motif si besoin ;
- bouton Annuler ;
- **focus restauré** après fermeture ;
- **pas de fenêtre modale imbriquée**.

## 4. États fonctionnels par fiche

Légende : ● présent dans Figma · ○ absent · — sans objet.

| Fiche | Chargement | Erreur | Hors ligne | Vide | Succès | Confirmation | Autres états |
|---|---|---|---|---|---|---|---|
| ACC-01 | ● (phase B) | — | ● réseau indisponible | — | — | — | Prototype S12 |
| ACC-02 | ● busy | ● invalid, required | ● offline | — | (vers ACC-03 ou ACC-06) | — | filled, visible, limited ; Web : session |
| ACC-03 | ● busy, *-wait | ● invalid, expired, unavailable | ○ | — | ● success | ● sceau | resent, limited, assistance, ready-after-resend |
| ACC-04 | ● busy | ● error, required | ● offline | — | ● success | ● animation | assistance |
| ACC-05 | ● checking, busy | ● error, weak, mismatch, expired, used, invalid | ● offline | — | ● success | ● animation | show-first, show-confirm, show-both |
| ACC-06 | ● loading-*, checking | ● error, revoked | ● offline | ● empty | ● ready-* | ● draft-confirm | web-only, eligible, late, switch, single-context |
| ACC-07 | ● sending, email-wait | ● identity-error, send-error, proof-rejected, institution-required, duplicate, invitation-expired | ● offline (×3) | ● search-empty | ● submitted | ● motion-submit | existing, invitation-* |
| ACC-08 | ● refreshing, checking-access, loading-approved, correction-sending | ● access-error, correction-error, refresh-refused | ● offline, refresh-offline | — | ● active, resubmitted | — | pending, correction(-locked), refused, unavailable, help-handoff |
| ACC-09 | ○ | ● overlay ou écran « erreur » | ● overlay erreur réseau | — | ● enregistrement, prefsaved | ● overlays de confirmation | abandon, déconnexion, correction, variantes conditionnelles |
| ACC-10 | ○ | ● error, localError | ○ | ● aucune-autre | ● sans-a, sans-b | ● overlays a, b, global, current | — |
| ACC-11 | ○ | — | ● offline (« Centre indisponible ») | ● empty, publicEmpty | — | — | public ou authentifié, catégories, articles |
| ACC-12 | ○ | ● replyError, fileError, sendError, validation | ○ | ○ **liste vide absente** | ● sent, success | ● replySend, close, discard | base, created, afterClose |
| ACC-13 | ○ | ● overlay unavailable | ○ | ● all-3 (0 non lue) | ● saved | ● saved | unread, older (pagination), prefsBlocked, permission |
| ACC-14 | — | ● revoked, suspended, expired | — | ● none | — | — | web-only (Mobile) |
| ACC-15 | ● checking | ● outage, failed | ● offline, cached | — | ● restored | ● résultat de simulation | maintenance, pending (synchronisation) |
| PUB-03 | ○ | — | ○ | ● Sans résultat, Aucun établissement | — | — | Fiche retirée |
| PUB-04 | ● Envoi | ● Erreur champs, Limite atteinte | ● Erreur réseau | — | ● Confirmation (avec référence) | ● Résumé avant envoi | — |
| PUB-05 | — | — | — | ● Aucun résultat | — | — | Recherche, 10 réponses |

⚠️ **E13 :** ACC-09 à ACC-13 et PUB-03 n'ont pas d'état de chargement maquetté, et ACC-12 n'a pas d'état « liste vide ». Le cahier (§12.4) impose « chargement local par squelette ou indicateur » et « état vide avec prochaine action ». **Deux options :** soit le designer complète ces états, soit on valide une règle générique (squelette dérivé de la ligne de liste). Je n'implémenterai **aucun** des deux sans validation.

## 5. Règles d'implémentation des interactions

1. **Succès uniquement après confirmation du serveur.** Les délais du prototype ne sont pas reproduits.
2. **Double soumission empêchée** : un bouton en état busy est désactivé (ACC-02, Règles).
3. **Les valeurs non sensibles sont conservées après une erreur.** Les mots de passe et les codes sont effacés.
4. **Erreurs au champ** (texte sous le champ), plus une synthèse en tête des longs formulaires (PUB-04, ACC-07, ACC-12).
5. **Réponses neutres :**
   - ACC-04 : réponse identique, que le compte existe ou non ;
   - PUB-07 et ACC-03 : messages qui ne révèlent rien.
6. **Après une déconnexion ou un changement de contexte**, les données privées sont purgées (ACC-06, ACC-10).
7. **Accessibilité des interactions :**
   - Flutter : `Semantics`, ordre de focus ;
   - Web : rôles ARIA, `aria-expanded` sur les accordéons, `aria-live` pour les statuts, focus piégé dans les boîtes de dialogue.
