# NAVIGATION — structure, shells et liens de prototype

> Sources :
> - Figma : page `00` (navigation) et sections ACC et PUB (prototypes) ;
> - cahier des charges : §12.2, §12.4 et §25.5 (« Liens de navigation par profil »).
>
> Les routes ci-dessous sont celles **proposées par le cahier** (« chemins proposés, pas des URL implémentées »).

---

## 1. Principes

| Règle | Source |
|---|---|
| Pas de menu métier avant l'authentification | Cahier §25.5 |
| Mobile : ACC-01 est le point d'entrée. Web : le visiteur arrive sur PUB-01 ou sur une route protégée. | Cahier §25.5 ; Figma ACC-01 « Périmètre / Web : aucun Splash Screen Web » |
| Les liens profonds passent par ACC-06 (contexte) ou ACC-14 (accès indisponible) | Cahier §25.5 |
| Le retour restaure les filtres ; un brouillon non enregistré demande une confirmation | Cahier §25.5 ; Figma ACC-06 `draft-confirm` |
| Le changement de contexte implique la confirmation du brouillon, la purge de l'ancien contexte et le rechargement | Figma ACC-06, Règles |

## 2. Parcours du socle commun (ACC), identique sur Mobile et sur Web

```
[Mobile] ACC-01 Démarrage (/m/demarrage)
   ├─ session absente / expirée ─────────────► ACC-02 Connexion (/connexion)
   ├─ plusieurs contextes ───────────────────► ACC-06 Choix du contexte (/espaces)
   ├─ accès natif indisponible ──────────────► ACC-14 (/acces-indisponible)
   └─ contexte actif autorisé ───────────────► Tableau de bord du rôle (hors périmètre Figma)

ACC-02 Connexion
   ├─ MFA exigé ─────► ACC-03 Vérification (/verification) ──► ACC-06 ou accueil
   ├─ Mot de passe oublié ─► ACC-04 (/mot-de-passe/oublie) ─(lien e-mail)─► ACC-05 (/mot-de-passe/reinitialiser) ─► ACC-02
   ├─ Rejoindre mon établissement (P02) ─► ACC-07 (/rattachement) ─► ACC-08 (/rattachement/:id) ─► ACC-06 si accepté
   │     sans compte : ACC-07 étape 1 ─(lien e-mail)─► ACC-05 (/activer-compte) ─► ACC-07 « adresse confirmée » (KNOWN_ISSUES §G1)
   ├─ Assistance ────► ACC-11 (/aide) ─► ACC-12 (/aide/tickets)
   ├─ Web uniquement ► ACC-14
   └─ Succès ────────► ACC-06 (/espaces) ─► Tableau de bord

Menu du compte (shell) : ACC-09 Profil (/compte) ─► ACC-10 Sessions (/compte/sessions)
                         ACC-13 Notifications (/notifications) via la cloche
                         ACC-11 Aide · Changer d'espace (ACC-06) · Déconnexion
Erreur 503 / maintenance : ACC-15 (/maintenance) ─► réessayer ─► destination initiale
```

Routes Flutter : préfixe `/m/` (`go_router`). Le cahier donne explicitement `/m/demarrage` et les routes des rôles (`/m/etudiant/...`). Pour les routes ACC natives, il propose les mêmes chemins que le Web ; ils seront **préfixés par `/m/`**, ce qui reste à confirmer.

Routes réalisées le 2026-12-08 (KNOWN_ISSUES §F à §J) :

| Écran | Web | Flutter |
|---|---|---|
| ACC-01 Démarrage | — (aucun splash Web) | `/m/demarrage` (route initiale) |
| ACC-02 Connexion | `/connexion` | `/m/connexion` |
| ACC-03 Vérification | `/verification` | `/m/verification` |
| ACC-04 Récupération | `/mot-de-passe/oublie` | `/m/mot-de-passe/oublie` |
| ACC-05 Nouveau mot de passe | `/mot-de-passe/reinitialiser?token=` (lien de l'e-mail) | `/m/mot-de-passe/reinitialiser?token=` |
| ACC-06 Choix de l'espace | `/espaces` | `/m/espaces` |
| ACC-07 Rattachement (création du compte à l'étape 1 sans session, KNOWN_ISSUES §G et §G1) | `/rattachement` ; lien d'invitation `/invitation?institution=&token=` (jeton retiré de l'adresse ; sans compte : étape 1 → « Invitation valide » → ACC-05) ; lien de confirmation `/confirmer-email?token=` ; lien d'activation `/activer-compte?token=` (écran ACC-05) | `/m/rattachement` (invitation, confirmation et activation : liens ouverts sur le Web) |
| ACC-08 Suivi du rattachement | `/rattachement/:id` | `/m/rattachement/:id` |
| ACC-09 Profil et sécurité du compte (KNOWN_ISSUES §H) | `/compte` (onglet Profil), `/compte/securite`, `/compte/preferences`, `/compte/correction` | `/m/compte`, `/m/compte/informations`, `/m/compte/securite`, `/m/compte/etablissement`, `/m/compte/etablissement/correction`, `/m/compte/preferences` |
| ACC-10 Appareils et sessions | `/compte/sessions` | `/m/compte/sessions` |
| ACC-11 Centre d'aide et contact, connecté ou public selon la session (KNOWN_ISSUES §M) | `/aide`, `/aide/recherche?q=`, `/aide/themes/:theme`, `/aide/articles/:article`, `/aide/contact` | `/m/aide`, `/m/aide/recherche?q=`, `/m/aide/themes/:theme`, `/m/aide/articles/:article`, `/m/aide/contact` |
| ACC-12 Mes tickets et nouvelle demande (KNOWN_ISSUES §L) | `/aide/tickets` (`?filtre=ouverts\|en-cours\|clotures`), `/aide/tickets/nouveau`, `/aide/tickets/:id` | `/m/aide/tickets` (`?filtre=`), `/m/aide/tickets/nouveau`, `/m/aide/tickets/:id` |
| ACC-13 Notifications et préférences (KNOWN_ISSUES §K) | `/notifications` (`?filtre=non-lues`), `/notifications/preferences` | `/m/notifications` (`?filtre=non-lues`), `/m/notifications/preferences` |
| ACC-14 Accès indisponible (KNOWN_ISSUES §I) | `/acces-indisponible?motif=revoked\|suspended\|expired\|none` | `/m/acces-indisponible?motif=web\|revoked\|suspended\|expired\|none` |
| ACC-15 Maintenance, réseau et reprise (KNOWN_ISSUES §J) | `/maintenance?motif=maintenance\|outage\|offline&retour=` | `/m/maintenance?motif=maintenance\|outage\|offline&retour=` |

## 3. Site public (PUB), Web uniquement

| Source | Destination | Route |
|---|---|---|
| Logo / Accueil | PUB-01 Landing | `/` |
| En-tête : Fonctionnalités | PUB-02 (sur PUB-02 : défilement vers `#profils`, KNOWN_ISSUES E14) | `/fonctionnalites` |
| En-tête, pied de page ou menu : À propos (toutes les pages ; les SCROLL_TO « about » de PUB-01 / PUB-02 et le panneau du menu ne sont plus appliqués) | Page « À propos » (**hors maquette**, ajoutée le 2026-12-08 à la demande du porteur, KNOWN_ISSUES E13) | `/a-propos` |
| En-tête : Établissements ; carte partenaire | PUB-03 | `/etablissements` |
| CTA « Demander une démonstration » ; Contact | PUB-04 | `/contact` |
| En-tête ou pied de page : Aide, FAQ | PUB-05 | `/faq` |
| Pied de page : Mentions, Confidentialité, Conditions, Cookies | PUB-06 | `/legal` (4 documents) |
| Pied de page ou QR : Vérifier un document | PUB-07 (lot E, **non maquettée**) | `/verification-document` |
| Connexion | ACC-02 Web | `/connexion` |
| Rejoindre mon établissement | ACC-07 Web | `/rattachement` |

Dans Figma, chaque format (Desktop, Tablette, Mobile Web) a son propre flow de prototype (`PUB-0x · Desktop`, `· Tablette`, `· Mobile Web`). Les transitions entre pages publiques sont représentées par les frames `PUB-01 / Transition / pub2 … pub7, about`. Le menu est repliable sur Tablette et Mobile Web (`PUB-0x / Menu …`).

## 4. Shells authentifiés

### 4.1 Mobile natif (Flutter) : 4 shells

Source : Figma `NAV / 02` (composants) et `NAV / 04` (maquettes 390 × 844).

| Shell | Bottom Bar (Figma) | Bottom Bar (cahier) | Écart |
|---|---|---|---|
| **Étudiant** | Accueil · Agenda · Cours · **Communauté** · Plus | §25.5 : Accueil · Agenda · Cours · Communauté (lot C) · Plus. §12.4 : Accueil · Agenda · Cours · **Résultats** · Plus | ⚠️ E3 : définir le 4ᵉ onglet en lot P, quand Communauté est désactivée |
| **Enseignant** | Accueil · Agenda · Groupes · Plus | Accueil · Agenda · Groupes · Plus | Conforme |
| **Pédagogie** | Accueil · Planning · Suivi · Plus | Accueil · Planning · Suivi · Plus | Conforme |
| **Administration locale** | Accueil · Suivi · Annonces · Plus | Accueil · Suivi · Annonces · Plus | Conforme |

Contenu des shells :
- **Menu « Plus »** (feuille du bas), avec une hauteur qui dépend du profil :

  | Profil | Hauteur |
  |---|---|
  | Étudiant | 500 px |
  | Enseignant | 340 px |
  | Pédagogie | 260 px |
  | Administration | 340 px |

  Pour l'étudiant, le cahier §25.5 place dans « Plus » : Résultats, Bibliothèque, Annonces, Événements, Messagerie, Carrière, Services, Mon compte, Aide, ainsi que Scolarité, Assiduité et Décisions.
- **App Bar multi-profils** : contexte (établissement et espace), titre, cloche (ACC-13), compte.
- **Maquettes de démonstration par profil** : Accueil, onglets, Plus, Mon compte, Notifications.

Les administrations centrale et les profils spécialisés n'ont **pas d'espace natif**. Le cas est traité par ACC-14 `web-only` (« Disponible sur le Web »).

### 4.2 Web : 11 profils

Source : Figma `Navigation / Web — NEXUS App Shell`, `NAV / 01` et `NAV / 03`.

Le shell Web comprend :
- une sidebar développée (264 px) ou compacte (80 px) ;
- une topbar de 76 px (sélecteur de contexte, cloche, compte) ;
- un menu du compte de 300 × 366.

Sidebar **étudiant**, relevée sur l'export `design-assets/reference/nav-web-sidebar-etudiant.png` :

| Groupe | Entrées |
|---|---|
| (en-tête) | Sélecteur de contexte « Université Démo · Espace étudiant » |
| ACADÉMIQUE | Accueil · Agenda · Cours · Résultats › · Scolarité · Assiduité |
| VIE UNIVERSITAIRE | Bibliothèque · Communauté |
| MON AVENIR | Carrière › · Services › |
| (pied) | Aide et assistance |

C'est conforme au §12.2 (Accueil, Agenda, Cours, Résultats, Bibliothèque, Communauté, Carrière, Services), avec Scolarité et Assiduité en plus, comme prévu au §25.5.

| # | Profil Figma | Composant de sidebar | Navigation prévue par le cahier (§12.2) |
|---|---|---|---|
| 01 | etudiant | `Navigation / Web / Sidebar développée` | Accueil, Agenda, Cours, Résultats, Bibliothèque, Communauté, Carrière, Services |
| 02 | enseignant | `…/enseignant/Sidebar *` | Tableau de bord, Affectations, Agenda, Supports, Évaluations, Notes, Annonces |
| 03 | pedagogique | `…/pedagogique/Sidebar *` | Programmes, Affectations, Planning, Examens, Lots de notes, Rapports |
| 04 | administration | `…/administration/Sidebar *` | Dossiers, Enseignants, Organisation, Habilitations, Annonces, Demandes, Rapports, Paramètres |
| 05 | centrale | `…/centrale/Sidebar *` | Établissements, Habilitations, Indicateurs, Audit, Fiches publiques, Contacts |
| 06 | bibliothecaire | `…/bibliothecaire/Sidebar *` | Menu dédié bibliothèque |
| 07 | vie (vie universitaire) | `…/vie/Sidebar *` | Menu dédié communauté et événements |
| 08 | moderateur | `…/moderateur/Sidebar *` | Menu dédié modération |
| 09 | insertion (stages) | `…/insertion/Sidebar *` | Menu dédié stages et insertion |
| 10 | entreprise (recruteur) | `…/entreprise/Sidebar *` | Menu dédié recrutement |
| 11 | support (exploitation) | `…/support/Sidebar *` | Menu dédié support |

> Les entrées exactes des sidebars 02 à 11 seront relevées nœud par nœud via `get_design_context` au moment du développement du shell. Le quota MCP actuel ne l'a pas permis.

Prototype des shells : 202 réactions (clic → navigation, Smart Animate 250 ms ease-out). Les flows s'appellent `NAV Web · {profil}` (11) et `NAV Mobile · {profil}` (4).

## 5. Flows de prototype (points de départ)

| Page | Nombre de flows | Exemples |
|---|---|---|
| 00 Fondations | 15 | `NAV Web · etudiant` … `NAV Web · support`, `NAV Mobile · etudiant` … `· administration` |
| 01 Mobile | ≈ 105 | `ACC-01 · Démarrage S12`, `ACC-02 · Mobile M12 + P02`, `ACC-02 · Nexus Fold Reveal`, `ACC-03 · Animation des six cases`, `ACC-06 · Changer d'espace · brouillon`, `ACC-07 · Confirmation animée`, `ACC-14 · Mobile · revoked`, `ACC-15 · Mobile · cached` |
| 02 Web | ≈ 120 | `ACC-02 · Web W02-A`, `ACC-02 · Contrôle de session Web`, `ACC-09 · Variante données académiques`, `PUB-01 · desktop / tablette / mobile-web`, `PUB-02 … PUB-06 · Desktop / Tablette / Mobile Web` |

⚠️ Certains noms de flows sont dupliqués (par exemple « ACC-04 · Récupération de compte ») et d'autres sont génériques (« Flow 2 », « Flow 3 »). Ce nettoyage est à faire côté design et n'a pas d'impact sur le développement.

## 6. Ce qui n'est PAS à développer

- Le contenu des tableaux de bord et des modules métier (ETU, MEN, ENS, MPE, PED, MAD, ADM, CEN, OPS). Les maquettes `*/Navigation/*` ne montrent que la navigation : « pas de contenu métier », « aucune maquette métier définitive ».
- PUB-07, qui n'est pas maquettée.
