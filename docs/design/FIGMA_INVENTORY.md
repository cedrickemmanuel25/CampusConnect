# FIGMA_INVENTORY — CAMPUS CONNECT · NEXUS 2027

> Inventaire en lecture seule du fichier Figma, réalisé le 2026-12-07 via le serveur MCP officiel Figma.
> Aucun élément du fichier n'a été modifié.

| Élément | Valeur |
|---|---|
| Fichier | `CAMPUS CONNECT — NEXUS 2027` |
| fileKey | `6YRdCtpzPhi7XmUYB31a4x` |
| URL | https://www.figma.com/design/6YRdCtpzPhi7XmUYB31a4x/CAMPUS-CONNECT-%E2%80%94-NEXUS-2027 |
| Référence fonctionnelle | `CAMPUS_CONNECT_Cahier_des_charges_canaux_maquettes.pdf` (248 p., « Projet soumis à validation · Décembre 2026 ») |
| Accès MCP | Connecté (compte Figma *Starter*, siège *View*). **Le quota mensuel d'appels MCP du plan Starter a été atteint en fin d'analyse.** |

---

## 1. Vue d'ensemble

| Page | ID | Contenu | Composants | Instances | Réactions prototype |
|---|---|---|---|---|---|
| `00 — NEXUS · Fondations` | `1:16` | Identité, couleurs, typographie, composants Auth/Access, navigation Web (11 profils) et Mobile (4 profils) | 121 (0 jeu de variantes) | 1 416 | 202 |
| `01 — Socle commun · Mobile` | `0:1` | ACC-01 → ACC-15, application native Flutter (390 × 844) | 28 (9 jeux de variantes) | 1 183 | 1 030 |
| `02 — Socle commun · Web` | `1:61` | ACC-02 → ACC-15 Web Desktop (1440 × 900) et PUB-01 → PUB-06 (Desktop, Tablette, Mobile Web) | 189 (26 jeux de variantes) | 2 004 | 3 344 |

**Organisation :** chaque fiche est une *Section* Figma au nom `NNN · ID / NN — Titre · Canal`. Elle contient :
- les frames d'écran, nommées `{Canal}/{Groupe}/{ID}/{état}`, par exemple `Mobile/Commun/ACC-03/expired` ou `Web/Public/PUB-04/Desktop` ;
- les légendes des frames ;
- des blocs de documentation (Titre, Métadonnées, Règles, Statut).

**Écart avec la convention du cahier :** le cahier des charges (§12, gabarits) propose les pages « 00 Design System / 01 Public / 02 Commun / 03 Mobile / 04 Web ». Le fichier utilise un autre découpage, ce qui ne pose pas de problème de lecture :
- **00 Fondations** ;
- **01 Mobile** ;
- **02 Web**, qui regroupe le socle commun Web et le site public.

### Volumétrie des écrans (frames d'écran complets, hors overlays)

| Canal | Format de frame | Nombre de frames | Fiches couvertes |
|---|---|---|---|
| Mobile natif (Flutter) | 390 × 844 | ≈ 300 états d'écran + 24 overlays (390 × 238 à 410) | ACC-01 → ACC-15 (15 fiches) |
| Web Desktop authentifié | 1440 × 900 | ≈ 330 états d'écran + 40 overlays (560 × 238 à 410) | ACC-02 → ACC-15 (14 fiches) |
| Web public Desktop | 1440 × 900 (+ vue longue 1440 × 7810) | 9 | PUB-01 → PUB-06 |
| Web public Tablette | 768 × 1024 | 9 | PUB-01 → PUB-06 |
| Web public Mobile Web | 390 × 844 | 9 | PUB-01 → PUB-06 |
| Navigation Web (démonstration de shell) | 1440 × 900 | 33 (11 profils × 3) | aucune fiche métier |
| Navigation Mobile (démonstration de shell) | 390 × 844 | 25 (4 profils) | aucune fiche métier |

> Le cahier des charges (p. 154) annonce « Socle commun : 15 maquettes Mobile et 14 maquettes Web (29 déclinaisons) ». **Le fichier Figma couvre exactement ce périmètre.**

---

## 2. Classification par canal

> Règle impérative : les maquettes **Mobile natif (Flutter)** et **Web responsive** sont distinctes et ne doivent jamais être mélangées. Elles sont séparées par page dans Figma.

| Canal | Cible technique | Où dans Figma | Préfixe de frame |
|---|---|---|---|
| **Mobile natif** | Application Flutter Android/iOS | Page `01`, et page `00` (composants `Auth / Mobile`, `Access / … Mobile`, `Navigation / Mobile`) | `Mobile/Commun/…`, `Mobile/Navigation/…` |
| **Desktop (Web authentifié)** | Front Web Laravel (React/TS ou Blade, décision D01) | Page `02` (ACC-02 → ACC-15), page `00` (`Navigation / Web`) | `Web/Commun/…`, `Web/Navigation/…` |
| **Desktop (Web public)** | Site public Laravel | Page `02` (sections 016 → 021) | `Web/Public/PUB-xx/desktop` |
| **Tablette** | Site public uniquement | Page `02` | `Web/Public/PUB-xx/tablette` (768 × 1024) |
| **Mobile Web** | Site public uniquement (responsive, pas Flutter) | Page `02` | `Web/Public/PUB-xx/mobile-web` (390 × 844) |

Les écrans Web authentifiés (ACC) n'ont **aucune déclinaison Tablette ni Mobile Web**, seulement du Desktop 1440. Voir [RESPONSIVE.md](RESPONSIVE.md).

---

## 3. Statut de validation

Les statuts ci-dessous reprennent uniquement ce qui est **écrit dans le fichier Figma** (champs « Statut », « Métadonnées » ou « Description »). Une fiche sans mention n'est pas considérée comme validée.

| Statut | Fiches / éléments | Source dans Figma |
|---|---|---|
| ✅ **Validé** | Identité de marque : logo vectoriel, monogramme, palette, typographie | Page 00 : « Identité approuvée · logo vectoriel original · variables de marque » |
| ✅ **Composition validée**, prototype à contrôler | **ACC-02 Mobile** (Connexion — Nexus Fold) | « COMPOSITION VALIDÉE · PROTOTYPE À CONTRÔLER » |
| 🟡 **En revue** | **ACC-03 Mobile** (« EN REVUE · PROTOTYPE SIMULÉ »), **ACC-07 Mobile + Web** (« Lot P · En revue ») | Champs Statut / Description |
| 🟠 **À valider** (explicite) | **ACC-01 Mobile** (Démarrage) | « MAQUETTE ET PROTOTYPE — À VALIDER » |
| ⚪ **Sans statut, donc à valider** | ACC-02 Web (marqué « W02-A corrigé »), ACC-03 Web, ACC-04 → ACC-06, ACC-08 → ACC-15 (Mobile + Web), PUB-01 → PUB-06, navigations Web et Mobile | Aucune mention de validation |

**Conséquence :** en appliquant strictement la consigne « ne crée aucun écran qui n'a pas été prévu ou validé », seuls l'identité et la composition d'ACC-02 Mobile sont aujourd'hui implémentables sans arbitrage. La liste des fiches à valider est dans [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md), §1.

Plusieurs sections portent un numéro de version, ce qui indique des itérations déjà arbitrées par le designer :
- ACC-09 Mobile **V3** et Web **W09-V4-C** ;
- ACC-11 **V2** (M11-B / W11-B) ;
- PUB-01 **Living Campus V5**.

Seule la dernière version est présente dans le fichier.

---

## 4. Inventaire détaillé — page `01 — Socle commun · Mobile` (Flutter)

Toutes les frames font 390 × 844, sauf les overlays.

| Fiche | Section(s) Figma (ID) | Écran principal (ID) | États / variantes | Overlays | Exigences |
|---|---|---|---|---|---|
| **ACC-01** Démarrage (Splash) | `28:2`, `31:20`, `31:49` | `28:6` ACC-01 · Splash Screen | Réseau indisponible (`31:24`) ; prototype technique S12 en 6 images clés : Impulsion, Champ numérique, Convergence, Matérialisation, Signature vectorielle, Chargement phase B | — | F-AUTH-02 |
| **ACC-02** Connexion — *Nexus Fold* (M12 + P02) | `36:180`, `38:181`, `38:709` | `36:184` `…/ACC-02/default` | filled, visible, busy, invalid, limited, offline, required ; animation motion-start / motion-reveal (« Nexus Fold Reveal », 680 ms) | — | F-AUTH-02 |
| **ACC-03** Vérification supplémentaire (OTP) | `45:507`, `45:590`, `51:1177` | `45:511` `…/ACC-03/default` | ready, filled, busy, required, invalid, expired, resent, limited, unavailable, success, filled-wait, required-wait, filled-limited, required-limited, ready-after-resend, assistance ; animation otp-wait-1/3/5, otp-ready-1/3/5, seal-pulse, seal-lock, seal-burst | — | F-AUTH-02 |
| **ACC-04** Récupération de compte | `58:1145`, `59:1158`, `59:1833` | `58:1149` | filled, required, busy, error, offline, assistance, success ; motion-01/02 (« Nexus Recovery ») | — | F-AUTH-03 |
| **ACC-05** Nouveau mot de passe | `63:1355`, `63:1496`, `63:3240` | `63:1359` | checking, weak, first-valid, mismatch, ready, show-first, show-confirm, show-both, busy, error, offline, expired, used, invalid, success ; motion-01/02 (« Secure Reset ») | — | F-AUTH-03 |
| **ACC-06** Choix établissement / rôle | `69:1949`, `69:2017` | `69:1952` | selected-, loading- et ready- pour student, teacher, admin ; checking, revoked, offline, error, web-only, empty, eligible, switch, switch-selected, switch-admin, draft-confirm, draft-admin, late, single-context | — | F-AUTH-02 |
| **ACC-07** Demande de rattachement étudiant | `86:2821`, `86:2875` | `86:2824` | 36 états : identity-filled/error, email-wait/failed/confirmed/resent, existing, institution, search, search-empty, institution-selected/filled/required, no-proof(-filled), proof, proof-added, proof-rejected, review(-no-proof), sending(-no-proof), send-error(-no-proof), offline(-no-proof), duplicate, submitted, invitation-info/valid/expired/review/sending/error/offline, motion-submit | — | F-AUTH-01 |
| **ACC-08** Suivi du rattachement | `99:3825`, `99:3900` | `99:3828` pending | refreshing, pending-updated, correction, correction-locked, refused, active, checking-access, access-error, offline, unavailable, loading-approved, help-handoff, correction-form, correction-edited, correction-sending, correction-error, resubmitted, refresh-offline, refresh-refused, refresh-correction | — | F-AUTH-01 |
| **ACC-09** Profil et sécurité — *Native Account V3* | `134:6027` | `134:6030` profil | modifier, securite, correction, preferences (aperçu ACC-13), institution | Déconnexion, Abandon des modifications, Enregistrement, Erreur réseau, Photo de profil, Confirmation photo, Confirmation de correction, Confirmation préférences | F-AUTH-03 |
| **ACC-10** Appareils et sessions | `7781:4996` | `134:6251` | sans-a, sans-b, aucune-autre | a, b, current (déconnexion locale), global, error, localError, a-last, b-last | F-AUTH-03, F-AUTH-05 |
| **ACC-11** Centre d'aide — *Native Support V2* | `7796:5065` | `7796:5142` home | public, results, empty, account, security, attachment, technical, offline, contact, cat-account, cat-security, cat-attachment, cat-technical, publiccontact, public-account, public-technical, publicResults, publicEmpty | search, searchPublic, handoff (vers ACC-12) | F-SUP-01 |
| **ACC-12** Mes tickets — *Native Tickets* | `54624:5240` | `54624:5253` all | listes all / open / progress / closed, chacune en base, created et afterClose ; détails de tickets ; reply, replyError, sent ; new, validation, filled, attached, fileError, sendError, success | category, upload, discard, sendChoice, replySend-×4, close-×4 | F-SUP-01 |
| **ACC-13** Notifications et préférences | `54632:5507` | `54632:5523` all-0 | all-, unread- et all-…-older pour les états 0 à 3 ; prefs, prefsBlocked | unavailable, permission, saved | F-NTF-01, F-NTF-02 |
| **ACC-14** Orientation Web / accès indisponible | `54655:5739` | `54655:5742` web-only | revoked, suspended, expired, none | — | F-AUTH-02, F-AUTH-05 |
| **ACC-15** Maintenance, réseau, reprise | `54659:5839` | `54659:5893` maintenance | outage, offline, cached, checking, failed, restored, pending | Résultat de simulation | F-CEN-03, F-CEN-04 |

Élément isolé hors fiche : instance `86:4333` « Visuel / Confirmation » (96 × 96).

---

## 5. Inventaire détaillé — page `02 — Socle commun · Web`

### 5.1 Web authentifié (Desktop 1440 × 900)

Les états reprennent ceux de la version Mobile, avec les différences listées ci-dessous.

| Fiche | Section(s) (ID) | Écran principal | Différences avec le Mobile |
|---|---|---|---|
| ACC-01 | — | — | **Pas de version Web**, conformément au cahier : le chargement est intégré à la page d'entrée. |
| ACC-02 Connexion — *Architectural Portal* (W02-A corrigé) | `37:181`, `39:524` | `37:185` | État supplémentaire **session** (contrôle de session Web) ; pas d'animation dédiée |
| ACC-03 Vérification | `46:976`, `46:1034`, `52:2050` | `46:980` | Code en une zone (carte de 440 px) ; mêmes animations OTP et Seal |
| ACC-04 Récupération | `58:2146`, `59:2962`, `59:3350` | `58:2150` | Identiques |
| ACC-05 Nouveau mot de passe | `63:4624`, `63:4714`, `63:5763` | `63:4628` | Identiques |
| ACC-06 Choix du contexte | `69:4586`, `69:4676` | `69:4589` | 5 rôles (student, teacher, admin, **central**, **company**) ; pas d'état web-only |
| ACC-07 Rattachement | `86:7399`, `86:7461` | `86:7402` | Identiques (36 états) ; instance isolée `86:9189` |
| ACC-08 Suivi | `99:8817`, `99:8914` | `99:8820` | Identiques |
| ACC-09 Profil — W09-V4-C | `134:15551` | `134:15554` | Écrans complets au lieu d'overlays : saisie, enregistre, abandon, erreur, deconnexion, prefdirty, prefsaved, prefabandon, prefplanning, prefvalidation, prefannonces, correctionfilled, correctionsent, avatar ; **variantes conditionnelles** données académiques et enseignant (saisie, enregistré, abandon) |
| ACC-10 Sessions (« GitHub Inspired ») | `7781:10136` | `134:15833` | Overlays de 560 × 320 |
| ACC-11 Centre d'aide — W11-B V2 | `7796:10645` | `7796:10697` | Overlays de 560 px |
| ACC-12 Tickets — *Support Workspace* | `54624:13303` | `54624:13317` | Identiques, overlays de 560 px |
| ACC-13 Notifications — *Notification Workspace* | `54649:12791` | `54632:13367` | Identiques |
| ACC-14 Accès indisponible — *Access Recovery* | `54655:13033` | `54655:13036` revoked | Pas d'état web-only (sans objet sur le Web) |
| ACC-15 Maintenance — *Service Continuity* | `54659:13390` | `54659:13438` | Identiques |

### 5.2 Site public (Desktop / Tablette / Mobile Web)

| Fiche | Section(s) | Desktop | Tablette | Mobile Web | Éléments complémentaires |
|---|---|---|---|---|---|
| **PUB-01** Landing — *Living Campus V5 · Cinematic Scroll* | `54664:13273` | `54664:13303` (+ vue longue `54666:13444`, 1440 × 7810) | `54664:13518` | `54664:13725` | Transitions vers les pages publiques (pub2 à pub7, about) ; menus tablette et mobile-web ; jeux FAQ ; sections **Campus Chapters** (`54702:13954`), **Clear Answers** (`54712:14119`), **Human Stories** (`54716:14535`) ; badges des magasins d'applications (`54719:14659`) ; photographies (`54682:14157`) |
| **PUB-02** Fonctionnalités — *Feature Explorer* | `54849:14703`, `54849:14893` | `54849:14704` | `54849:14768` | `54849:14820` | Explorateur par profil (4 variantes) ; 24 fiches de détail (6 par profil) ; « Destination à recréer » (`54849:14872`) ; menu mobile |
| **PUB-03** Établissements participants | `54879:15993`, `54879:16166` | `54879:15994` | `54879:16057` | `54879:16112` | Annuaire avec 6 états : Tous, Nom, Ville, Sans résultat, Aucun établissement, Fiche retirée ; fiches publiques de démonstration ; « Contact à relier » ; menus |
| **PUB-04** Contact / démonstration | `54886:16299`, `54886:16454` | `54886:16300` | `54886:16357` | `54886:16406` | Formulaire avec 12 états : Initial, Limite atteinte, Saisi établissement / entreprise / autre, Erreur champs, Résumé ×3, Envoi, Confirmation, Erreur réseau |
| **PUB-05** Aide publique et FAQ | `54891:16895`, `54891:17065` | `54891:16896` | `54891:16958` | `54891:17012` | Recherche interactive en 18 vues : Accueil, Recherche, 5 catégories, Réponses 1 à 10, Aucun résultat |
| **PUB-06** Mentions / confidentialité / conditions / cookies | `54906:17291` | 4 frames | 4 frames | 4 frames | 4 documents × 3 formats = 12 frames |
| **PUB-07** Vérification d'un document | — | — | — | — | **Absente.** Fiche du lot E, hors pilote. |

Ordre des sections de la vue longue PUB-01 Desktop :
1. En-tête public
2. hero
3. hero-scene-1
4. hero-scene-2
5. hero-scene-3
6. features
7. profiles
8. about
9. app
10. faq
11. cta
12. footer

---

## 6. Inventaire — page `00 — NEXUS · Fondations`

| Bloc | IDs | Contenu |
|---|---|---|
| Marque | `1:38`, `1:42` | Composants « Brand / Logo horizontal · LINK » (336 × 115) et « Brand / Monogramme · LINK » (144 × 144) |
| Nuances | `1:43` → `1:57` | Cobalt `#2563EB`, Solar `#F59E0B`, Porcelain `#F5F7FB`, Graphite `#172033`, Blanc `#FFFFFF` |
| Typographie | `1:58` → `1:60` | Display / Sora, Body / Plus Jakarta Sans, Caption |
| Auth / ACC-02 | `36:297` | Identifiant, Mot de passe, Bouton principal (Mobile et Web) |
| Auth / ACC-03 | `45:504` | Code de vérification (Mobile et Web), cases OTP (Mobile et Web), Sceau de sécurité |
| Auth / ACC-04 | `58:1134` | Enveloppe, Identifiant de récupération (Mobile et Web) |
| Access / ACC-06 | `69:1928`, `74:2654`, `79:2681` | Cartes de contexte (Mobile et Web), 5 photos de démonstration, 3 illustrations d'état |
| Access / ACC-07 | `86:2810`, `93:3641` | Champs (Mobile et Web), illustrations upload et submitted |
| Access / ACC-08 | `99:3812` | Événement de chronologie (Mobile et Web) |
| Navigation Web — App Shell | `104:5207` | 11 destinations × {Développé, Compact} × {Neutre, Actif} ; Sidebar développée (264) et compacte (80) ; Topbar développée et compacte ; Menu du compte |
| NAV / 01 — Web par profil | `113:5060` | Sidebars développée et compacte pour 10 profils supplémentaires ; Topbar multi-profils |
| NAV / 02 — Mobile par profil | `114:5472` | App Bar multi-profils ; Bottom Bars pour 4 profils (un composant par onglet actif) ; Menus « Plus » ; Menu du compte multi-profils |
| NAV / 03 — Web, 11 profils | `115:5603` | 33 maquettes 1440 × 900 (développée, compacte, compte), « navigation uniquement, pas de contenu métier » |
| NAV / 04 — Mobile, 4 profils | `116:8746` | 25 maquettes 390 × 844, « aucune maquette métier définitive » |

---

## 7. Couverture du registre du cahier des charges

| Groupe du cahier | Nb de fiches | Présentes dans Figma | Couverture |
|---|---|---|---|
| PUB (site public) | 7 | PUB-01 → PUB-06 | 6/7 (PUB-07, lot E, absente) |
| ACC (socle commun) | 15 | ACC-01 → ACC-15 (Mobile), ACC-02 → ACC-15 (Web) | 15/15 |
| ETU (étudiant, Mobile + Web) | 38 | Aucune | 0/38 |
| MEN (enseignant mobile) | 10 | Aucune | 0/10 |
| ENS (enseignant Web) | 12 | Aucune | 0/12 |
| MPE (pédagogie mobile) | 6 | Aucune | 0/6 |
| PED (pédagogie Web) | 13 | Aucune | 0/13 |
| MAD (admin locale mobile) | 5 | Aucune | 0/5 |
| ADM (admin locale Web) | 22 | Aucune | 0/22 |
| CEN (administration centrale) | 15 | Aucune | 0/15 |
| OPS (profils spécialisés) | 9 | Aucune | 0/9 |
| **Total** | **152** | **21 fiches** | **≈ 14 %** |

Les shells de navigation des 11 profils Web et des 4 profils Mobile existent. En revanche, **aucun écran métier (tableaux de bord, agenda, cours, notes, etc.) n'est maquetté.** Les maquettes `Mobile/Navigation/*/Accueil` et `Web/Navigation/*` sont des démonstrations de navigation (« pas de contenu métier ») et **ne remplacent pas** ETU-01, MEN-01, etc.

---

## 8. Écarts avec le cahier des charges et points à vérifier

| # | Sujet | Cahier des charges | Figma | Décision attendue |
|---|---|---|---|---|
| E1 | **Typographie** | « Inter ou Poppins, à valider sur appareils réels » (§12.1, §12.4) | **Sora** (titres) + **Plus Jakarta Sans** (texte), « Identité approuvée » | Confirmer Sora + Plus Jakarta Sans, sur la base de la décision « Logo, icône, typographie… Porteur + design » |
| E2 | **Bleu universitaire `#123C70`** | Couleur officielle pour les titres et les repères institutionnels | Utilisé 184 fois mais **absent des variables** ; les titres utilisent surtout Graphite `#172033` | Ajouter `#123C70` aux tokens ou confirmer son rôle secondaire |
| E3 | **Bottom bar étudiant** | §12.4 : Accueil, Agenda, Cours, **Résultats**, Plus. §25.5 : Accueil, Agenda, Cours, **Communauté (lot C)**, Plus | Communauté (version §25.5) | Préciser le comportement en lot P, quand Communauté n'est pas activée |
| E4 | **Tailles de texte** | Mobile : corps 16 sp, libellés 14 sp. Web : corps 16 px, tableaux 14 px | Beaucoup de textes en 10,5 à 13 px (Bold 13 est la taille la plus fréquente) | Accepter ou ajuster, à vérifier pour l'accessibilité |
| E5 | **Gabarits** | Mobile 360 et 390 dp, tablette 768/1024, Web 1280 et 1440, reflow jusqu'à 320 px | Mobile 390 seulement ; Web authentifié en 1440 seulement ; tablette et Mobile Web pour PUB uniquement | Définir les règles responsive des écrans ACC Web (voir RESPONSIVE.md) |
| E6 | **PUB-01 Hero** | « Fond bleu universitaire, composition graphique abstraite légère, sans fausse capture d'application » ; « aucun témoignage inventé » | Scroll cinématique avec **11 images générées** (Living Campus, Human Stories, Portraits 1 à 4) | Vérifier que les « Human Stories » ne sont pas des témoignages fictifs |
| E7 | **Badges des magasins** | « magasins seulement après publication » | Composants `Store / … / Avant publication` | Confirmer l'état « avant publication » affiché |
| E8 | **PUB-01 sections** | 4 espaces, bénéfices par profil, **3 étapes**, **partenaires**, téléchargement, FAQ, CTA, pied de page | hero, features, profiles, about, app, faq, cta, footer | Vérifier visuellement où se trouvent « 3 étapes » et « partenaires » (masqués si aucun partenaire publié) |
| E9 | **PUB-02** | Pas de détail | Frame « Destination à recréer » | Clarifier le sens de ce frame |
| E10 | **PUB-03** | Établissement absent → PUB-04 | Frame « Contact à relier » | Lien à finaliser dans le prototype |
| E11 | **ACC-07, règles** | — | « Après soumission : ACC-08 (à concevoir) » alors qu'ACC-08 existe | Texte de documentation à mettre à jour |
| E12 | **ACC-03, ACC-05** | MFA et politique de mot de passe à arbitrer (D05) | Hypothèses : code e-mail de 6 chiffres, délais de 3 s / 5 s ; 12 caractères minimum | Arbitrer la décision D05 |
| E13 | **États de chargement** | Squelette ou indicateur pour toutes les listes | Absents pour ACC-09, ACC-10, ACC-11, ACC-12 (liste), ACC-13 ; ACC-12 n'a pas d'état « liste vide » | Concevoir ces états ou valider une règle générique |
| E14 | **Flows de prototype** | — | Doublons de noms (« ACC-04 · Récupération de compte » répété environ 12 fois) et flows nommés « Flow 2 » et « Flow 3 » | Nettoyage côté design, sans impact sur le développement |

---

## 9. Ressources graphiques exportées

Elles sont stockées dans [`/design-assets`](../../design-assets/README.md) : logo, monogramme, 7 illustrations SVG, 16 photographies et planches de référence. Le détail et les précautions d'usage sont dans [`design-assets/README.md`](../../design-assets/README.md).

Les ressources restantes n'ont pas pu être exportées, car le **quota MCP Starter est atteint** :
- icônes de navigation nommées ;
- badges des magasins en SVG ;
- illustrations PUB-02 et PUB-03.
