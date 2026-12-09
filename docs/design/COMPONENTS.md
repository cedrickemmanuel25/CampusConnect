# COMPONENTS — inventaire Figma et composants réutilisables à développer

> Les composants Figma sont listés avec leurs variantes. La seconde partie propose le **catalogue de composants de code**. Ce catalogue est séparé entre **Flutter (Mobile natif)** et **Web**, et ne fait jamais de mélange entre les deux.
> Aucun de ces composants n'est développé à ce stade.

---

## 1. Composants Figma

### 1.1 Page `00 — NEXUS · Fondations`

Cette page contient 121 composants simples. **Il n'y a aucun jeu de variantes** : les états sont des composants séparés.

| Groupe | Composants | Canal |
|---|---|---|
| **Brand** | `Brand / Logo horizontal · LINK`, `Brand / Monogramme · LINK` | Commun |
| **Auth / ACC-02** | `Auth / Mobile / Identifiant`, `… / Mot de passe`, `… / Bouton principal` (340 px) ; `Auth / Web / Identifiant`, `… / Mot de passe` (374 px), `… / Bouton principal` (288 px) | Mobile et Web séparés |
| **Auth / ACC-03** | `Auth / Mobile / Code de vérification`, `Auth / Web / Code de vérification`, `Auth / OTP / Case mobile` (48 × 58), `Auth / OTP / Case web` (54 × 60), `Auth / Vérification / Sceau de sécurité` (96) | Mobile et Web séparés |
| **Auth / ACC-04** | `Auth / Recovery / Enveloppe` (96), `Auth / Recovery / Identifiant Mobile`, `Auth / Recovery / Identifiant Web` | Mobile et Web séparés |
| **Access / ACC-06** | `Access / Contexte / Mobile` (110 × 224), `Access / Contexte / Web` (182 × 224) ; illustrations `Contrôle interrompu`, `Continuité Web`, `Aucun espace` (320 × 220) | Mobile et Web séparés, illustrations communes |
| **Access / ACC-07** | `Access / ACC-07 / Champ Mobile` (342), `… / Champ Web` (480) ; `Illustration upload`, `Illustration submitted` (300 × 180) | Mobile et Web séparés |
| **Access / ACC-08** | `Access / ACC-08 / Événement Mobile` (310), `… / Événement Web` (448) | Mobile et Web séparés |
| **Navigation Web** | `Navigation / Web / {Accueil, Agenda, Cours, Résultats, Scolarité, Assiduité, Bibliothèque, Communauté, Carrière, Services, Assistance} / {Développé, Compact} / {Neutre, Actif}`, soit 44 composants | Web |
| | `Navigation / Web / Sidebar développée` (264 × 900), `Sidebar compacte` (80 × 900), `Topbar développée` (1176 × 76), `Topbar compacte` (1360 × 76), `Menu du compte` (300 × 366) | Web |
| | `Navigation / Web / {enseignant, pedagogique, administration, centrale, bibliothecaire, vie, moderateur, insertion, entreprise, support} / Sidebar {développée, compacte}`, soit 20 composants | Web |
| | `Navigation / Web / Topbar multi-profils / {Développée, Compacte}` | Web |
| **Navigation Mobile** | `Navigation / Mobile / App Bar multi-profils` (390 × 154) | Mobile |
| | `Navigation / Mobile / {etudiant, enseignant, pedagogique, administration} / Bottom Bar / {onglet actif}` (390 × 94), soit 17 composants | Mobile |
| | `Navigation / Mobile / {profil} / Menu Plus` (342 px de large), soit 4 composants | Mobile |
| | `Navigation / Commun / Menu du compte multi-profils` (342 × 366) | Mobile |

### 1.2 Page `01 — Socle commun · Mobile`

Cette page contient 9 jeux de variantes et 6 composants simples.

| Composant | Propriétés et variantes |
|---|---|
| `ACC-09 / Champ e-mail` | État = default, error, focus |
| `ACC-09 / Champ téléphone` | État = default, focus |
| `ACC-09 / Bouton` | Type = Primaire, Désactivé, Secondaire, Danger |
| `ACC-09 / Interrupteur` | Actif = Oui, Non |
| `ACC-09 / Données institutionnelles` | Type = Commun, Professionnel, Académique |
| `ACC-09 / Bloc professionnel conditionnel` | Type = Commun, Enseignant |
| `ACC-09 / Formulaire de correction` | État = Vide, Renseigné |
| `ACC-10 / Ligne session · Mobile` | Appareil = Mobile, Ordinateur |
| `ACC-13 / Interrupteur` | État = Activé, Désactivé |
| `ACC-09 / Ligne de réglage` | Composant simple |
| `ACC-11 V2 / Ligne catégorie` (342 × 69), `ACC-11 V2 / Ligne article` (342 × 76) | Composants simples |
| `ACC-12 / Ligne ticket · Mobile` (342 × 112) | Composant simple |
| `ACC-13 / Ligne notification · Mobile` (342 × 109) | Composant simple |
| `ACC-15 / Bandeau hors ligne` (342 × 106) | Composant simple |

### 1.3 Page `02 — Socle commun · Web`

Cette page contient 26 jeux de variantes et 20 composants simples.

| Composant | Propriétés et variantes |
|---|---|
| `ACC-10 / Ligne session · Web` (1124 × 248) | Appareil = Mobile, Ordinateur |
| `ACC-13 / Interrupteur` | État = Activé, Désactivé |
| `ACC-11 V2 / Ligne catégorie` (630 × 82), `… / Ligne article` (550 × 52) | Composants simples |
| `ACC-12 / Ligne ticket · Web` (1272 × 88), `ACC-13 / Ligne notification · Web` (1100 × 91), `ACC-15 / Bandeau hors ligne` (1100 × 78) | Composants simples |
| `PUB-01 / FAQ / {desktop, tablette, mobile-web}` | État = Fermé, Ouvert |
| `Campus Chapters / {1440, 768, 390}` | Espace = Académique, Professionnel, Administratif, Communautaire |
| `Clear Answers / {1440, 768, 390}` | Question = Aucune, 1, 2, 3, 4 |
| `Human Stories / {1440, 768, 390}` | Profil = Étudiants, Enseignants, Établissements, Entreprises |
| `PUB-02 / Explorateur / {desktop, tablette, mobile-web}` | Profil = Étudiants, Enseignants, Établissements, Entreprises |
| `PUB-02 / Carte / {desktop, tablette, mobile-web}`, `PUB-02 / Détail fonctionnalité` | Composants simples (24 contenus de détail) |
| `PUB-03 / Annuaire / {Desktop, Tablette, Mobile Web}` | État = Tous, Nom, Ville, Sans résultat, Aucun établissement, Fiche retirée |
| `PUB-03 / Fiche annuaire / {Desktop, Tablette, Mobile Web}` | Composants simples |
| `PUB-04 / Formulaire / {Desktop, Tablette, Mobile Web}` | État = Initial, Limite atteinte, Saisi établissement, Saisi entreprise, Saisi autre, Erreur champs, Résumé établissement, Résumé entreprise, Résumé autre, Envoi, Confirmation, Erreur réseau |
| `PUB-04 / Champ / {Desktop, Tablette, Mobile Web}` | Composants simples |
| `P05-H / Recherche interactive / {Desktop, Tablette, Mobile Web}` | Vue = Accueil, Recherche, Connexion, Rattachement, Mobile et Web, Confidentialité, Support, Aucun résultat, Réponse 1 à 10 |
| `P05-H / Résultat / {0, 1, 2}` | Composants simples (un par format) |
| `Store / Google Play / Avant publication`, `Store / App Store / Avant publication` (165 × 52) | Composants simples |

**Observations pour le développement :**
- Dans Figma, les composants sont souvent **dupliqués par canal et par breakpoint**, par exemple `/1440`, `/768` et `/390`. En code, un seul composant Web responsive couvrira les trois breakpoints. Le rendu visuel de chaque taille reste conforme à sa maquette.
- Les états des éléments de navigation sont des composants séparés (Neutre et Actif) et non des variantes. En code, ce sera **un composant avec des propriétés** (`active`, `collapsed`).
- Les écrans contiennent environ 4 600 instances. Pour chaque écran, `get_design_context` permettra de relier précisément les instances à leurs composants maîtres.

---

## 2. Catalogue des composants de code à créer (après validation)

### 2.1 Flutter — Mobile natif (`lib/ui/…`)

Les composants communs aux 4 shells de rôle sont implémentés **une seule fois**.

| Composant Flutter | Source Figma | Variantes et propriétés | Fiches utilisatrices |
|---|---|---|---|
| `NexusLogo` (horizontal, monogramme) | `Brand / *` | taille | ACC-01, ACC-02, shells |
| `NexusAppBar` | `Navigation / Mobile / App Bar multi-profils` | contexte (établissement et espace), titre, cloche avec badge, retour | Tous les écrans authentifiés |
| `NexusBottomBar` | `Navigation / Mobile / {profil} / Bottom Bar / *` | profil (4), onglet actif | Shells étudiant, enseignant, pédagogie et admin |
| `NexusPlusMenu` (feuille du bas) | `Navigation / Mobile / {profil} / Menu Plus` | profil, modules activés | Shells |
| `AccountMenu` | `Navigation / Commun / Menu du compte multi-profils` | profils disponibles | Shells, ACC-06 |
| `NexusButton` | `Auth / Mobile / Bouton principal`, `ACC-09 / Bouton` | primaire, secondaire, désactivé, danger, chargement | Tous |
| `NexusTextField` | `Auth / Mobile / Identifiant`, `ACC-07 / Champ Mobile`, `ACC-09 / Champ e-mail` et `Champ téléphone` | default, focus, error, required, disabled ; aide ; message d'erreur sous le champ | ACC-02, ACC-04, ACC-07, ACC-09, ACC-12 |
| `NexusPasswordField` | `Auth / Mobile / Mot de passe` | masqué ou visible, force (ACC-05) | ACC-02, ACC-05 |
| `OtpCodeField` | `Auth / Mobile / Code de vérification`, `Auth / OTP / Case mobile` | 6 cases visibles, **une seule saisie logique** accessible, collage | ACC-03 |
| `SecuritySeal` (animé) | `Auth / Vérification / Sceau de sécurité` | pulse, lock, burst | ACC-03, ACC-05 |
| `ContextCard` | `Access / Contexte / Mobile` | rôle, établissement, sélectionné | ACC-06 |
| `StateIllustration` | `Access / Illustration / *`, `ACC-07 / Illustration *`, `Recovery / Enveloppe` | type | ACC-04, ACC-06, ACC-07, ACC-14 |
| `TimelineEvent` | `Access / ACC-08 / Événement Mobile` | confirmé, non réalisé | ACC-08 |
| `NexusSwitch` | `ACC-09 / Interrupteur`, `ACC-13 / Interrupteur` | activé, désactivé, verrouillé | ACC-09, ACC-13 |
| `SettingRow` | `ACC-09 / Ligne de réglage` | icône, libellé, valeur, chevron | ACC-09 |
| `SessionRow` | `ACC-10 / Ligne session · Mobile` | appareil mobile ou ordinateur, session courante | ACC-10 |
| `HelpCategoryRow`, `HelpArticleRow` | `ACC-11 V2 / Ligne *` | — | ACC-11 |
| `TicketRow` | `ACC-12 / Ligne ticket · Mobile` | statut (ouvert, en cours, clos) en texte | ACC-12 |
| `NotificationRow` | `ACC-13 / Ligne notification · Mobile` | lue ou non lue | ACC-13 |
| `OfflineBanner` | `ACC-15 / Bandeau hors ligne` | hors ligne, en cache, synchronisation en attente | ACC-15, global |
| `NexusBottomSheet` (fenêtre interactive) | Overlays ACC-09 à ACC-15 (390 × 238 à 410) | confirmation, erreur, information, choix | ACC-09 à ACC-15 |
| `StatusScreen` (gabarit) | ACC-14 et ACC-15 | illustration, titre, message, actions | ACC-14, ACC-15 |
| `SkeletonList` | — (à concevoir, voir l'écart E13) | — | Listes |

### 2.2 Web (`resources/…` ou `src/…` selon la décision D01)

| Composant Web | Source Figma | Variantes et propriétés | Usage |
|---|---|---|---|
| `AppShell` | `Navigation / Web / Sidebar *` et `Topbar *` | profil (11), sidebar développée ou compacte | Tout l'espace authentifié |
| `Sidebar`, `SidebarItem` | `Navigation / Web / {destination} / {Développé, Compact} / {Neutre, Actif}` | actif, compact, sous-menu (chevron), groupes de sections | Espace authentifié |
| `Topbar` | `Navigation / Web / Topbar multi-profils` | sélecteur de contexte, cloche, compte | Espace authentifié |
| `AccountMenu` | `Navigation / Web / Menu du compte` | — | Espace authentifié |
| `PublicHeader` (navbar publique) | `En-tête public` (PUB-01 à PUB-06), menus tablette et mobile-web | desktop, menu repliable | Site public |
| `PublicFooter` | Section `footer` (PUB-01) | — | Site public |
| `Button` | `Auth / Web / Bouton principal` | primaire, secondaire, danger, désactivé, chargement | Tous |
| `TextField`, `PasswordField`, `SelectField`, `TextArea`, `FileUpload` | `Auth / Web / *`, `ACC-07 / Champ Web`, `PUB-04 / Champ / *` | default, focus, error, required ; libellé permanent ; erreur au champ ; synthèse des erreurs | ACC, PUB-04 |
| `OtpCodeField` | `Auth / Web / Code de vérification`, `Auth / OTP / Case web` | une seule zone de saisie | ACC-03 |
| `Modal` / `Dialog` (fenêtre interactive) | Overlays Web de 560 px | confirmation, erreur, information ; focus piégé et restauré ; pas de modale imbriquée | ACC-09 à ACC-15 |
| `ContextCard` | `Access / Contexte / Web` | 5 rôles | ACC-06 |
| `TimelineEvent` | `Access / ACC-08 / Événement Web` | — | ACC-08 |
| `SessionRow`, `TicketRow`, `NotificationRow`, `HelpCategoryRow`, `HelpArticleRow`, `OfflineBanner`, `Switch` | Versions Web des lignes ACC | — | ACC-10 à ACC-15 |
| `Accordion` | `PUB-01 / FAQ / *`, `Clear Answers / *`, `P05-H / Recherche interactive` | ouvert ou fermé ; navigation au clavier | PUB-01, PUB-05 |
| `TabsExplorer` | `PUB-02 / Explorateur / *`, `Campus Chapters / *`, `Human Stories / *` | 4 profils ou 4 espaces | PUB-01, PUB-02 |
| `FeatureCard`, `FeatureDetail` | `PUB-02 / Carte / *`, `PUB-02 / Détail fonctionnalité` | — | PUB-02 |
| `DirectorySearch`, `InstitutionCard` | `PUB-03 / Annuaire / *`, `PUB-03 / Fiche annuaire / *` | 6 états | PUB-03 |
| `ContactForm` | `PUB-04 / Formulaire / *` | 12 états | PUB-04 |
| `LegalLayout` (sommaire interne) | PUB-06 | 4 documents | PUB-06 |
| `StoreBadge` | `Store / * / Avant publication` | avant ou après publication | PUB-01 |

### 2.3 Règles de développement des composants

1. **Une seule source de valeurs :** les tokens décrits dans [DESIGN_SYSTEM.md](DESIGN_SYSTEM.md). Aucune couleur ni taille en dur dans les composants.
2. **Conformité visuelle :** chaque composant est vérifié contre la capture Figma de son nœud (l'ID est indiqué ci-dessus) avant d'être utilisé dans un écran.
3. **Pas de capture d'écran comme interface :** seules les photos et illustrations listées dans `design-assets/` sont des images. Tout le reste est construit en vrais composants.
4. **États :** chaque composant interactif expose les états default, focus, disabled, error et loading, selon sa maquette.
5. **Accessibilité :**
   - libellés accessibles ;
   - cibles de 48 dp (Android), 44 pt (iOS) et au moins 24 px sur le Web (objectif 44 px) ;
   - focus visible ;
   - statut toujours exprimé par du texte.
