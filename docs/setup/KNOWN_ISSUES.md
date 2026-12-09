# Problèmes connus et décisions ouvertes — CAMPUS CONNECT

Légende : 🔴 bloquant pour une étape future · 🟠 action humaine / administrateur requise · 🟡 à surveiller · ⚪ information

## A. Machine Windows

### 🟠 A1. `JAVA_HOME` machine invalide
La variable **machine** `JAVA_HOME` vaut `C:\Program Files\Java\jdk-17\bin`, un dossier qui n'existe pas (et qui pointerait de toute façon sur `bin\`, ce qui est incorrect). La variable **utilisateur** a été corrigée vers le JBR d'Android Studio et prend le dessus pour l'utilisateur courant ; les scripts du projet l'imposent aussi.
**Correction (administrateur, facultative)** — PowerShell lancé « en tant qu'administrateur » :
```powershell
[Environment]::SetEnvironmentVariable('JAVA_HOME', $null, 'Machine')
```
puis retirer `C:\Program Files\Java\jdk-17\bin` du `Path` machine (Paramètres › Système › Informations système › Paramètres avancés › Variables d'environnement).

### 🟠 A2. Deux `adb` dans le PATH
`C:\adb\platform-tools\adb.exe` (35.0.2, dans le `Path` machine) coexiste avec l'adb du SDK (platform-tools 37.0.3). Deux versions différentes du serveur adb se coupent mutuellement (« adb server version doesn't match »). L'entrée utilisateur du SDK est placée en tête du `Path` utilisateur, mais Windows place le `Path` **machine** avant le `Path` utilisateur.
Les scripts du projet forcent l'adb du SDK. **Correction (administrateur)** : retirer `C:\adb\platform-tools` du `Path` machine, si aucun autre outil n'en dépend.

### 🟡 A3. Dossier `platform-tools.backup` dans le SDK
`sdkmanager` a renommé l'ancien platform-tools (2025-09) en `%LOCALAPPDATA%\Android\Sdk\platform-tools.backup` pendant sa mise à jour et n'a pas pu le supprimer ; il affiche depuis l'avertissement « Observed package id 'platform-tools' in inconsistent location ». Laissé en place (règle : ne rien supprimer). Suppression sans risque quand vous le souhaitez :
```powershell
Remove-Item "$env:LOCALAPPDATA\Android\Sdk\platform-tools.backup" -Recurse
```

### ⚪ A4. Autres JDK présents
Un JDK 23 (`C:\Program Files\Java\jdk-23`, `javac 23.0.1`) est accessible dans le PATH. Il n'est pas utilisé : Gradle/Flutter utilisent le JBR 21.0.7 d'Android Studio (`flutter config --jdk-dir` = `C:\Program Files\Android\Android Studio\jbr`, et `JAVA_HOME`).

### ⚪ A5. MariaDB XAMPP sur 3306
Le service Windows `mysql` (XAMPP, MariaDB 10.4.32, démarrage automatique) occupe 3306 pour d'autres projets. Il n'a pas été modifié. CAMPUS CONNECT utilise sa propre instance MySQL 8.4 sur **3307**. Attention aux outils graphiques qui se connectent par défaut à 3306.

### ⚪ A6. MySQL 8.4 non démarré automatiquement
L'instance n'est pas un service (pas de droits administrateur). Après un redémarrage du PC : `.\scripts\mysql-start.ps1` (fait automatiquement par `start-dev.ps1` et `start-backend.ps1`). Deux processus `mysqld.exe` sont normaux (moniteur + serveur).

### 🟡 A7. Mémoire vive : 8 Go
Gradle (≈ 1,5 Go), l'API, Vite, VS Code et le navigateur en parallèle remplissent la mémoire. L'émulateur a été supprimé au profit d'un téléphone physique. Après un build Android : `cd mobile\android; .\gradlew --stop` libère la mémoire du démon Gradle.

### 🟡 A8. Nouveaux terminaux
Les variables utilisateur modifiées ne s'appliquent qu'aux terminaux ouverts **après** leur modification. Redémarrer VS Code une fois.

## B. Projet

### 🟡 B1. Nom du dossier
Le dossier racine s'appelle `Campus Connect` (avec une espace) ; la consigne indiquait `CAMPUS-CONNECT`. Il n'a pas été renommé (fichiers existants, session de travail ouverte dessus). Les scripts gèrent l'espace. Un renommage reste possible, VS Code fermé, sans autre impact.

### ⚪ B2. Dépôt Git imbriqué
`git init -b main` a été fait dans le dossier du projet, qui se trouve lui-même dans un dépôt Git plus large (dossier utilisateur). Aucun commit n'a été fait.

### ⚪ B3. Laravel 13 au lieu de 12
Le cahier cite la documentation Laravel 12.x ; la version stable installée est la 13.45.0 (PHP 8.4). Sanctum, CORS et les migrations utilisés sont identiques en 12 et 13. À signaler si une contrainte impose la 12.

### ⚪ B4. TypeScript épinglé en 6.0.x
Le gabarit Vite proposait TypeScript 7 ; `typescript-eslint` 8.74 n'accepte que `<6.1.0`. TypeScript est épinglé `~6.0.3`.

### ⚪ B5. Flutter : mise à niveau disponible
`flutter upgrade` propose une version plus récente ; elle n'a pas été appliquée (« ne réinstalle pas les outils déjà fonctionnels »). La 3.47.9 compile et lance le projet.

### 🔴 B6. iOS
Configuration iOS préparée (bundle, nom affiché, ATS réseau local) mais **non compilable sous Windows** : macOS + Xcode + CocoaPods nécessaires. Signature Apple (compte développeur) à prévoir.

### 🔴 B7. Signature Android release
Aucune clé de signature n'est créée ; `flutter build apk --release` signe avec la clé debug par défaut. À créer avant toute distribution (action humaine : conservation de la clé).

### 🟠 B8. URL de production inconnues
`mobile/env/prod.json` contient `https://api.example.invalid` et `frontend-web/.env.production` laisse `VITE_API_BASE_URL` vide. À renseigner quand l'hébergement sera choisi.

## C. Design system (décisions ouvertes, non tranchées)

Reprises de `design-tokens/tokens.json → $meta.openDecisions` et de `docs/design/`. Les valeurs Figma ont été conservées ; rien n'a été résolu en silence.

| Id | Sujet | Figma | Cahier | Appliqué dans les tokens |
|---|---|---|---|---|
| V2 | Typographie | Sora (titres) + Plus Jakarta Sans (texte), « Identité approuvée » | Inter ou Poppins (§12.1, §12.4) | Figma, décision non tranchée |
| V3 | Bleu universitaire `#123C70` | utilisé 184 fois, absent des variables | couleur des titres et repères institutionnels | `color.brand.university`, statut `observed` |
| E4 | Tailles de texte | nombreux textes 10,5–13 px | corps 16, libellés 14 | 5 styles Figma déclarés (44/28/16/14/12) ; tailles mesurées écran par écran au développement |
| V5 | Breakpoints Web authentifié | 1440 uniquement | 1280/1440, test 1024, reflow 320 | `proposed` (xs320, sm480, md768, lg1024, xl1280), en attente |
| DS-topbar | Hauteur topbar Web | 76 px | 56–64 px | Figma (76) |
| — | Marge latérale mobile | 24 px | 16 px | 24 px, note dans le token |

### 🟠 C1. Logo SVG non assemblé
Le logo est exporté en 3 parties ; leurs positions relatives exactes doivent être relues dans Figma (quota MCP épuisé). Les parties sont copiées dans `assets/brand/` sans assemblage.

### 🟠 C2. Icônes non exportées
Le jeu d'icônes des maquettes n'a pas pu être exporté (quota Figma MCP Starter épuisé). À exporter manuellement depuis Figma (SVG) ou après renouvellement du quota.

## D. Backend — écarts du MLD, propositions et décisions à valider (2026-12-07)

Le backend couvre tout le catalogue « routes et contrats » du cahier (vérifié route par route, voir `API.md`) ; 60 tests de fonctionnalité passent. Les points ci-dessous sont des **choix provisoires** faits pour avancer sans inventer de règle : chacun reste à confirmer.

### 🔴 D1. Rendu des documents officiels (DOC)
Le PDF est produit par un rendu minimal interne (`app/Domain/Documents/BasicPdf.php`) : texte brut, champs autorisés du modèle, référence et code de vérification. Il **n'utilise pas** le fichier du modèle institutionnel (logo, mise en page, cachet) et **n'affiche pas de QR code** : aucune bibliothèque PDF/QR n'est installée et le format de positionnement des champs n'est pas défini. À décider avant tout usage réel (bibliothèque libre type FPDI + générateur QR, et format de modèle). Aucune signature n'est simulée.

### 🟠 D2. Tables ou colonnes absentes du MLD
| Besoin du cahier | Écart | Choix provisoire |
|---|---|---|
| Règlement LMD : année d'effet, référence source | pas de colonnes dans `grading_rules` | stockées dans `rule_data.meta` |
| UE obligatoire (contrat pédagogique) | pas d'indicateur dans `teaching_units` | type `required` / `elective` fourni à la saisie |
| Historique daté des sites d'une classe | `class_campuses` sans dates | changement refusé s'il reste des séances futures |
| Rectification de jury | pas de table d'éligibilité | instantané dans `jury_decisions.source_snapshot` ; session `{code}-R{n}` |
| Préférences de tableau de bord | pas de table dédiée | `notification_preferences` |
| Rapports (F-STA-01) | pas de table de rapports | résultat en cache 24 h, pas de `download_url` (aucune permission d'export) |
| Attestation de stage (RG-32) | aucune table de « preuve de stage validée » | émission refusée `SOURCE_UNAVAILABLE` |
| Justificatifs d'entreprise (F-PRO-01) | pas de colonne de pièce dans `companies` | vérification sur nom, référence d'immatriculation et contact |
| Thème des conseils (ETU-32) | pas de colonne thème dans `career_guides` | recherche par titre seulement |
| Système source des imports (F-CEN-05) | pas de colonne dans `import_jobs` | rapporté `csv_upload` |
| Auteur d'une offre commerciale | pas de colonne dans `commercial_plans` | auteur lu dans `audit_logs` pour exiger un approbateur distinct |
| Seuil de masquage des petits groupes | non fixé | `CAMPUS_REPORT_SMALL_GROUP_THRESHOLD` vide = aucun masquage |

### 🟠 D3. Routes secondaires hors catalogue
Nécessaires à des écrans validés mais absentes du catalogue : `POST service-types` (DEM) ; PRO : `POST /companies`, `GET /me/companies`, `GET /companies`, `GET /offers`, `GET /offers/{id}`, `POST /offers/{id}/status`, `GET /me/professional-profile`, `GET|POST /career-guides`, `POST /career-guides/{id}/status` ; CEN : `GET|PATCH /central/commercial-plans`, `GET /central/public-content`, `GET /central/role-approvals`, `GET /central/role-assignments`, `GET /institutions/{i}/entitlements` (projection locale en lecture).

### 🟠 D4. Règles proposées (à valider par les décideurs du registre §25.1)
- **Parcours** : candidat créé `pending` jusqu'à l'approbation de l'admission ; transitions non antidatées ; affectation de campus : classe et salle vont au premier site de la liste.
- **Jury** : premier membre = président ; quorum obligatoire dans `rule_data.jury.quorum` ; publication approuvée par un membre autre que le président ; propositions `pass/fail/review/incomplete` traduites par `rule_data.jury.decision_codes` ; `retake.mode` requis pour utiliser les rattrapages.
- **Assiduité** : politique dans les paramètres de l'établissement (valeurs par défaut §10.8) ; « excusé » réservé aux absences ; motifs en texte libre.
- **Bibliothèque** : schéma `access_rule` (audience, rôles, téléchargement).
- **Annonces** : publiées immédiatement ; pas d'endpoint d'annonce nationale centrale dans le catalogue.
- **Support** : agent identifié par son contexte central ; catégories proposées ; routage vers l'agent le moins chargé.
- **Site public** : types de contact (démo, partenariat, information, autre).
- **DOC** : codes de type (`certificate`, `transcript`, `success_attestation`, `convocation`, `card`, `internship_attestation`) et champs autorisés par source ; `validity_policy` = `none` | `months` | `enrollment_end` ; code de vérification aléatoire de 160 bits conservé haché (SHA-256) ; l'émission par un émetteur habilité vaut approbation (pas d'endpoint d'approbation d'émission séparé) ; un seul document actif par inscription, type et source ; l'attestation de réussite exige le code « réussite » du règlement ; la convocation exige une épreuve publiée à venir ; modèles approuvés par `document.template.approve` (séparation par permission, pas de colonne auteur).
- **PRO** : toute personne connectée peut soumettre une entreprise et en devient recruteur après vérification ; statuts `received/reviewing/interview/accepted/rejected/withdrawn` ; champs transmissibles `full_name, email, headline, skills, summary` ; offres et conseils visibles des comptes ayant un rattachement étudiant actif ; offre créée en brouillon sauf `publish=true` ; pas de contrôle d'activation du lot E pour PRO (routes de compte, sans établissement).
- **CEN** : modules désactivables `PAR, CAM, ASS, LMD, BIB, COM, MSG, ANN, DEM, DOC, STA` (le socle ne l'est pas) ; sans configuration, un module est actif ; quota de stockage appliqué à tout nouveau dépôt ; `seat_limit` enregistré mais non appliqué ; l'activation d'un contrat ne règle pas les modules (droit `central.entitlement.manage` séparé) ; incidents `api/database/queue/storage/backup/notifications/integrations` × `critical/high/medium/low` ; disponibilité, latence et sauvegardes affichées `unavailable` (aucune télémétrie) ; audience des contenus publics `public | users | institution:{id}`, HTML refusé ; décisions de confidentialité `route/accept/partial/refuse`, preuve obligatoire pour une décision finale.
- **Comptes centraux** : `php artisan campus:bootstrap-central` amorce uniquement un rôle sensible vacant (sécurité, approbateur, administrateur central) ; tout le reste passe par F-CEN-07.

### 🟠 D5. Sécurité et exploitation
- **MFA** non implémentée (registre §25.1, « MFA par opération sensible ») : aucune opération Web sensible n'exige encore de second facteur.
- **Analyse des fichiers** : contrôle de type réel uniquement ; aucun antivirus installé.
- **Notifications externes** : aucun fournisseur push / e-mail configuré → livraisons enregistrées `skipped` ; la notification interne est toujours créée.
- **D03 / D12** (doubles inscriptions refusées par défaut ; groupe suffisant sans contrat pédagogique) : décisions ouvertes, voir `config/campus.php` et `LocalScope`.
- **Processus de fond** : la file de travaux (`queue:work`) et l'outbox (`campus:outbox --loop`) doivent tourner — `start-dev.ps1` les ouvre, sinon `scripts\start-workers.ps1 -Kind queue|outbox`. En production : superviseur de processus + `schedule:run` chaque minute.

## E. Front Web — écrans publics PUB (2026-12-07)

Intégration depuis l'export local du plugin NEXUS Design Exporter (`figma-export/`), le quota MCP Figma étant épuisé.

### 🟠 E1. Contenus masqués sur décision du porteur
- **PUB-01 « Human Stories »** (`SECTION|profiles`, 4 portraits « Étudiants / Enseignants / Établissements / Entreprises » et bouton « Explorer tous les profils ») : non affichée tant que de vrais témoignages autorisés n'existent pas.
- **Bloc « CAMPUS CONNECT sur mobile » du pied de page et badges Google Play / App Store** : masqués (application non publiée).
- **Lien « Vérifier un document officiel »** du pied de page : masqué, l'écran PUB-07 n'étant pas maquetté.

### 🟡 E2. Illustrations composées rendues en SVG
Les aperçus d'écrans de PUB-01 (« CJ / Aperçu réel 1…3 » et « Digital Experience / Présentation produit ») sont des maquettes miniatures, pas des éléments d'interface : ils sont exportés en SVG (mode « Calques en SVG » du plugin) et affichés comme images décoratives, une source par format (`pages/public/home/illustrations.ts`). Tant que les fichiers ne sont pas dans `src/assets/public/illustrations/`, l'emplacement reste vide.

### 🟡 E3. Liens sans destination dans Figma ou vers des écrans non intégrés
- « Découvrir les fonctionnalités » (Campus Chapters) n'a pas d'interaction dans Figma : relié à PUB-02 (`/fonctionnalites`).
- « Aide » du menu tablette / mobile : pas de lien dans Figma, relié à PUB-05 (`/faq`).
- « Connexion » (`/connexion`, ACC-02) et « Rejoindre / Demander un rattachement » (`/rattachement`, ACC-07) : écrans pas encore intégrés, les adresses aboutissent provisoirement à l'écran technique.
- Clic sur l'ensemble de `SECTION|faq` (→ PUB-05) non reproduit : il intercepterait les clics de l'accordéon ; le bouton « Consulter l'aide publique » assure la navigation.

### 🟡 E4. Responsive
Les maquettes existent en 1440, 768 et 390 px. Seuils retenus : Desktop ≥ 1024, Tablette 768–1023, Mobile Web < 768 ; entre deux maquettes, les largeurs sont fluides (aucune maquette intermédiaire). Quelques chevauchements des maquettes ont été corrigés (bouton « Découvrir l'application » de la tablette qui recouvre la présentation produit de 13 px).

### 🟡 E5. Contenus et API
- Les textes de PUB-01 sont ceux des maquettes ; l'API `GET /public/content` (clés FAQ / accueil) n'est pas encore branchée.
- PUB-04 : les profils du formulaire (établissement, entreprise, autre) devront être associés aux types de l'API `demo | partnership | information | other` (voir D4 « Site public »).

### 🟡 E6. Hero PUB-01 en défilement immersif
Dans Figma, les 4 scènes sont empilées et reliées par des SCROLL_TO. Sur demande du porteur (« la landing page est immersive », 2026-12-07), le Web les rend dans une scène fixée à l'écran (sticky) : chaque hauteur d'écran défilée active la scène suivante, la photographie active s'agrandit (450 ms ease-in-out, durée des SMART_ANIMATE du fichier) et le titre apparaît en fondu. Les 4 états, leurs textes et l'ordre des photographies sont ceux des maquettes ; les ancres `#accueil`, `#scene-2…4`, et les photographies cliquables restent actifs ; compteur « 0N / 04 · … », flèche ←, traits d'étape et bouton « Suivant ↓ / Explorer ↓ » retirés à la demande du porteur le 2026-12-08 (le défilement seul fait avancer les scènes). Animations coupées si `prefers-reduced-motion`. La scène occupe toujours la hauteur de l'écran sous l'en-tête : sur un écran moins haut que la maquette (812 px en Desktop), le titre, les espacements et la rangée de photographies se réduisent en proportion (photographies aux proportions de la maquette, jamais aplaties).

### 🟡 E7. « Nos espaces » : 4 cartes complètes sur une même ligne
Choix du porteur le 2026-12-08 (la galerie « Campus Chapters » de la maquette — panneau cobalt + 3 vignettes — ne lui convenait pas ; versions fixée, empilée, en bandes recadrées puis « texte + rangée » écartées). Chaque espace est une carte : photographie entière au format 4:3 (« Administratif », carrée à l'origine, légèrement recadrée), numéro, « Espace … », accroche, texte, 3 points, note et « Découvrir les fonctionnalités » ; ni compteur « 0N / 04 », ni icône. Desktop : 4 colonnes ; Tablette / Mobile Web : même ligne avec défilement horizontal au doigt. À l'arrivée de la section, les cartes montent l'une après l'autre ; au survol, contour cobalt et photographie qui se resserre. Les textes, les 4 espaces et leurs photographies restent ceux des maquettes ; la mise en forme ne suit plus le composant Figma.

### 🟡 E8. PUB-02 Fonctionnalités (2026-12-08)
- **Fiche « Détail fonctionnalité » incohérente dans Figma** : dans les 24 superpositions `Détail / <profil> / <fonctionnalité>` (54874:15833…), le champ « Exemple » affiche le canal (« Mobile + Web »…) et le champ « Canal » affiche « ↗ » ; seul le composant maître porte un exemple (« Ex. Relire un cours avant un devoir. »). Le Web affiche profil, titre, accent, bénéfice, canal, disponibilité et « Fermer », **sans ligne d'exemple** (aucun exemple validé par fonctionnalité). À corriger dans Figma si des exemples sont attendus.
- Superposition centrée sans voile, comme dans le prototype (overlayBackground NONE) ; Échap ou « Fermer » la referment.
- En-tête sur PUB-02 : « Fonctionnalités » défile vers « L'université, autrement. », « À propos » vers l'« À propos » de la page ; pied de page : « Fonctionnalités » défile vers « Des possibilités pour chacun. » (SCROLL_TO des maquettes).
- Hero : même principe que PUB-01 (hauteur de l'écran sous l'en-tête, titre et espacements réduits en proportion sur un écran moins haut que la maquette).
- Quelques chevauchements de texte des maquettes tablette (« Campus Connect, partout avec vous. », « À propos ») sont remplacés par des écarts de 12 px.
- Le jeton `font.size.94` (statut observed) a été ajouté pour le titre du hero.

### 🟡 E9. PUB-03 Établissements (2026-12-08)
- **Aucune fiche fictive** : les fiches « Université / Grande école de démonstration » et la mention « Fiches fictives utilisées pour la démonstration. » de la maquette ne sont pas reprises. L'annuaire lit `GET /public/institutions` (filtres `q` et `city`) ; base vide aujourd'hui → état « Aucun établissement n'est encore publié. ».
- **Champs absents de l'API** : « État » (« Établissement pilote ») n'existe pas dans la projection publique → non affiché. Le « Type » est affiché tel que stocké dans `institutions.type` (texte libre, sans libellés validés).
- **Liste des villes** : aucun service ne la fournit ; elle est déduite des fiches publiées (lecture sans filtre). À remplacer par un service dédié si besoin.
- **Fiche retirée** : à l'ouverture d'une fiche, `GET /public/institutions/{slug}` vérifie qu'elle est toujours publiée ; un 404 la retire de la liste et affiche « Une fiche n'est plus disponible dans l'annuaire. » sous le titre « Établissements disponibles ».
- **Indisponibilité de l'API** (non maquettée) : une ligne neutre « L'annuaire est momentanément indisponible. Réessayez dans quelques instants. » au style de la mention « Info ».
- Superposition « PUB-03 / Contact à relier » (« Le formulaire de contact sera disponible prochainement. ») non reprise : PUB-04 existe, « Contacter Campus Connect » y mène directement, comme les autres boutons de la page.
- La fiche publique reçoit un contour Border/Subtle (absent de la maquette) pour rester visible sur fond blanc, sans voile comme dans le prototype.
- Lecture de toutes les pages de résultats (100 par page, 10 pages au plus) : la maquette ne prévoit pas de pagination.

### 🟡 E10. PUB-04 Contact (2026-12-08) — correspondance des types **à valider**
- **Types de demande** : la maquette propose « Établissement / Entreprise / Autre », l'API attend `demo | partnership | information | other`. Correspondance retenue, d'après les messages d'exemple de chaque état : Établissement → `demo`, Entreprise → `partnership`, Autre → `information` (`other` inutilisé). À confirmer par le porteur.
- Les valeurs d'exemple de la maquette (« Camille Exemple », « Organisation de démonstration », messages pré-remplis, référence « CC-EX7K4M2Q ») ne sont pas reprises : champs vides au départ, référence réelle renvoyée par l'API (`CT-…`).
- Envoi : cookie CSRF Sanctum puis `POST /public/contact-requests` avec `Idempotency-Key` (`pub04-<uuid>`) créée à chaque « Vérifier ma demande » et réutilisée par « Réessayer » (une seule demande enregistrée). Vérifié contre l'API réelle avec une requête refusée (422) — aucune demande de test n'a été enregistrée ; les états Confirmation, Erreur réseau et Limite atteinte ont été vérifiés avec des réponses simulées dans le navigateur.
- 422 du serveur : les champs en erreur (`error.fields`) reprennent les messages de la maquette. Erreur 5xx : même alerte que la coupure réseau (« La connexion a été interrompue. Votre message est conservé. »).
- « Réessayer plus tard » (limite atteinte) ramène au formulaire rempli, comme le prototype (CHANGE_TO Saisi).
- Correctif transverse : `toApiError` (`services/http/client.ts`) lit désormais le format d'erreur réel de l'API `{ error: { message, fields } }` (il lisait `errors`, format Laravel par défaut).
- Jeton ajouté : `color.status.successStrong` (#087443, observed) pour « Demande envoyée ».

### 🟡 E11. PUB-05 Aide publique (2026-12-08)
- **Contenus** : les 10 questions, réponses, catégories et liens sont repris mot pour mot des vues « Réponse 1 à 10 » de « P05-H / Recherche interactive » (`pages/public/help/faq.ts`). Contenu statique : aucun service d'aide publique n'existe côté API.
- **Recherche libre** : la maquette ne montre que des sujets prédéfinis. La saisie filtre réellement les 10 questions (chaque mot saisi doit figurer dans la question, la réponse ou la catégorie, sans tenir compte des accents). Libellé des résultats d'une saisie libre : « N résultat(s) » (la maquette ne montre que « 2 résultats · <catégorie> » pour un sujet).
- **Suggestions** : « Connexion », « Rattachement » et « Application mobile » ouvrent le sujet correspondant (comme le prototype) ; « Paiement » est une saisie libre qui aboutit, comme dans la maquette, à « Aucune question trouvée ».
- Une réponse ouverte depuis « Recherches populaires » s'affiche dans son sujet (saisie et puce du sujet actives), comme le prototype (ex. RESULT|2 → Réponse 3, saisie « Rattachement »).
- Le moteur garde la hauteur de la maquette (386 / 402 / 465) comme minimum et s'allonge si une recherche libre renvoie plus de 3 résultats.
- Clavier (non maquetté) : Échap ferme la réponse, puis efface la recherche ; le focus passe sur la question à l'ouverture d'une réponse et revient sur la ligne d'origine avec « ← Retour aux résultats ». Survol et focus des lignes : fond Blue Soft (couleur de la suggestion mise en avant).
- Liens des réponses vers `/connexion`, `/rattachement` (écrans ACC non intégrés, cf. E3) et `/legal/confidentialite` (PUB-06).
- « Aide » (en-tête), « Aide publique » et « Questions fréquentes » (pied de page) défilent vers le moteur de recherche sur `/faq` (SCROLL_TO du prototype).

### 🟡 E12. PUB-06 Informations légales (2026-12-08)
- **Textes provisoires de la maquette** : les quatre documents (mentions légales, confidentialité, conditions, cookies) sont repris mot pour mot (`pages/public/legal/documents.ts`), y compris « Date d’application : non fixée » et les mentions « seront précisées avant l’ouverture ». L'éditeur, l'hébergeur, le responsable de traitement, les durées de conservation et l'inventaire des traceurs **restent à fournir** avant mise en ligne ; aucun texte juridique n'a été inventé.
- Routes : `/legal/mentions-legales`, `/legal/confidentialite`, `/legal/conditions`, `/legal/cookies` ; les onglets « DOC|n » sont des liens entre ces pages (onglet courant `aria-current="page"`). Pas de page `/legal` seule (non maquettée).
- « Dans ce document » : défilement vers l'article (SCROLL_TO du prototype), sommaire non collant (rien dans la maquette ne l'indique).
- Fil d'Ariane : seul « Accueil » est un lien (dans la maquette, tout le texte mène à l'accueil).
- Encadré « Une question sur vos données ? » entièrement cliquable vers PUB-04, comme le cadre NAV|contact ; espace insécable avant « ? » pour éviter un « ? » isolé sur Mobile Web.
- Le pied de page reste celui des autres pages publiques : « Vérifier un document officiel » et les badges des magasins sont masqués (E1).
- Vérifié à 1440 / 768 / 390 (largeur de contenu de la maquette) : écart de 0 à 7 px en bas de page selon la coupure des lignes.

### 🟠 E13. Page « À propos » hors maquette (2026-12-08)
- **Écran non maquetté**, créé à la demande explicite du porteur (« Créer une page /a-propos »). Dans Figma, « À propos » n'est qu'une section : SECTION|about « Comment ça marche ? » de PUB-01, « À propos » de PUB-02 et panneau « PUB-01 / Transition / about » du menu ; depuis PUB-03 à PUB-06, NAV|about et ENDGO|about mènent à PUB-02.
- **Version 1 (remplacée le même jour)** : la page assemblait le bandeau d'introduction de PUB-06, la section « À propos de CAMPUS CONNECT » de PUB-02 et « Comment ça marche ? » de PUB-01, sans texte nouveau.
- **Version 2 (refusée par le porteur le même jour)** : six sections rédigées à partir du cahier (§5.1 à 5.4, 6.1, 7.1, 7.5, 8.1, 8.3) : repères, « Réunir les services, sans confondre les responsabilités » et objectifs, quatre familles de modules, profils avec étiquettes Mobile / Web, quatre cartes « Confiance et gouvernance », déploiement. Le porteur n'a validé ni les cartes ni la section « Réunir les services… ». Erreurs relevées : le §5.1 présenté comme un constat alors que le cahier le qualifie d'« hypothèses à confirmer auprès du pilote » ; règles internes (droits vérifiés côté serveur, etc.) reprises comme texte public ; répartition §7.5 (D10 ouverte) présentée comme acquise.
- **Version 3 (remplacée le même jour par la version 4)**, demandée par le porteur (« un écran professionnel d'à propos comme les autres sites web ») : mise en page éditoriale sans cartes, avec texte et photographies en alternance. Six sections : présentation centrée et grande photo, mission (« Connecter. Apprendre. Réussir. » et trois piliers), plateforme (les quatre espaces, puis mobile et Web avec les trois étapes), publics (quatre profils avec photo), déploiement (§5.4), puis un appel à l'action. Contenu dans `pages/public/about/content.ts`, chaque bloc annoté de sa source.
  - **Textes repris tels quels des maquettes validées** : piliers (scènes du héros et espaces de PUB-01), quatre espaces avec nom, accroche et texte (« Campus Chapters » de PUB-01), étapes (« Comment ça marche ? » de PUB-01), publics avec titre, présentation et action (« Explorateur de profils » de PUB-02), appel à l'action (profil « Établissements » de PUB-02), note « publication non confirmée · liens officiels après publication » (PUB-01).
  - **Textes rédigés, à valider** : le titre principal (adapté de la section « À propos » de PUB-02) ; le chapeau, la phrase « Les informations sont les mêmes… » et le paragraphe « Chacun se connecte… » (résumés du §5.2) ; la phrase de mission (synthèse des quatre espaces de PUB-01 et de la section « À propos » de PUB-02) ; le paragraphe de déploiement (§5.4) ; les titres de section (« Notre mission », « La plateforme », « Toute votre vie universitaire, réunie au même endroit. », « Quatre espaces pour accompagner chaque parcours. », « Sur mobile et sur le Web, avec un seul compte. », « Pour qui », « Pensée pour toute la communauté universitaire. »).
  - Photos des maquettes Web, sept au total, sans doublon. **Aucune statistique, aucun témoignage, aucun établissement cité.**
  - Les composants `home/HowItWorks`, `features/AboutCampusConnect` et `shared/PageIntro` (extraits pour la version 1) ne sont plus utilisés par cette page, mais restent utilisés par PUB-01, PUB-02 et PUB-06.
  - Mise en page conçue avec les seuls jetons `--cc-*`, vérifiée à 1440 / 768 / 390 (aucun débordement horizontal, sept images chargées).
- **Version 4 (actuelle)** : le porteur a fourni une **maquette image** de la page (« voici à quoi doit ressembler l'écran à propos, garde les couleurs de Campus Connect »). La page la reproduit, de haut en bas :
  - fil d'Ariane, surtitre « À PROPOS DE CAMPUS CONNECT », titre « Relier les campus. *Ouvrir les possibles.* » (seconde ligne Cobalt) et chapeau à droite ;
  - photographie `living-campus-partager` avec la carte « NOTRE AMBITION » (« Connecter. Apprendre. Réussir. », lien « Découvrir notre vision → » vers `#vision`) ;
  - bandeau « Dans cette page » : Notre origine, Notre vision, Nos principes, Notre communauté (ancres `origine`, `vision`, `principes`, `communaute`) ;
  - « LE PROJET » : « Un point de départ : simplifier la vie universitaire. » et deux paragraphes ;
  - « NOTRE VISION » (fond Porcelain) : photographie `living-campus-apprendre`, « Construire un écosystème universitaire connecté. », lien « Découvrir les fonctionnalités ↗ » ;
  - « NOTRE APPROCHE » : « Trois principes fondateurs. » (Centralisation, Indépendance, Évolutivité) ;
  - « NOTRE COMMUNAUTÉ » (fond Porcelain) : Étudiants, Enseignants, Établissements, Entreprises ;
  - « CONSTRUISONS LA SUITE » : « Faisons avancer l'université ensemble. », boutons « Contacter le projet ↗ » (`/contact`) et « Voir les établissements » (`/etablissements`).
  - **Textes** : tous viennent de la maquette image ; ils sont considérés comme fournis par le porteur. Contenu dans `pages/public/about/content.ts`. Les textes rédigés de la version 3 ne sont plus utilisés.
  - **Écarts à la maquette image** : pied de page partagé inchangé (bleu Cobalt, et non marine) ; liens de l'en-tête non soulignés gardés en Cobalt (foncés sur l'image), seule la page courante est soulignée (cf. E14).
  - Sauvegarde de la version 3 : scratchpad `apropos-v3`.
  - Vérifié à 1440 / 783 / 405 : aucun débordement horizontal, images chargées. Testés : les quatre liens « Dans cette page » et « Découvrir notre vision », qui amènent la section juste sous l'en-tête ; destinations des autres liens.
- **Liens** : depuis le 2026-12-08, à la demande du porteur (« Fonctionnalités et À propos sont 2 écrans différents »), « À propos » mène **toujours** à `/a-propos`, depuis l'en-tête, le pied de page et le menu tablette / mobile, sur toutes les pages. Les SCROLL_TO « about » de PUB-01 et PUB-02 et le panneau « PUB-01 / Transition / about » du menu ne sont plus appliqués (écart aux maquettes).
- Pour éviter les copies, les sections réutilisées sont devenues des composants partagés, sans changement de valeur : `home/HowItWorks`, `features/AboutCampusConnect`, `shared/PageIntro`. PUB-01, PUB-02 et PUB-06 ont été remesurés après extraction : positions identiques.
- **À valider par le porteur** : la version 4, et la mise en page à reprendre si une maquette « À propos » est produite dans Figma.

### 🟠 E14. PUB-02 Fonctionnalités — mise en page refondue hors maquette (2026-12-08)
- **Écart volontaire à la maquette validée**, demandé par le porteur. Historique de la journée :
  1. « refaire l'écran fonctionnalité à zéro en gardant les couleurs » : textes PUB-02 gardés, style de la page « À propos » ;
  2. « Fonctionnalités et À propos ont le même écran, ce sont 2 écrans différents » : héros immersif de la maquette rétabli, section « À propos » retirée, et lien « À propos » toujours vers `/a-propos` (E13) ;
  3. « refaire l'écran Fonctionnalités en partant de zéro, un écran professionnel » : page produit en deux colonnes. Refusée (« ne me convient pas, inspire-toi des sites web ou des plateformes de design ; garde les couleurs de Campus Connect ») ;
  4. version « bento » (Apple, Vercel). Refusée : « ça ressemble à quelque chose fait par l'IA » ;
  5. **version actuelle** : le porteur a fourni une **maquette image** de l'écran attendu (« voici à quoi doit ressembler l'écran, garde les couleurs de Campus Connect »). L'écran la reproduit, voir « Version actuelle (étape 5) » ci-dessous.
- **Version actuelle (étape 5, maquette fournie par le porteur)**, de haut en bas :
  - **héros** : surtitre « CAMPUS CONNECT », « La vie universitaire, *plus simple et connectée.* » (seconde ligne Cobalt), chapeau, boutons « Explorer les fonctionnalités → » (vers `#profils`) et « Comment accéder ? » (vers `#acces`). Photographie `living-campus-decouvrir` à droite, fondue vers le blanc ; placée sous le texte sur mobile ;
  - ~~bandeau de repères~~ (« Un espace adapté à votre rôle », « Sur mobile et sur le Web », « Accès aux données privées ») : **supprimé** à la demande du porteur le même jour ;
  - **explorer par profil** (`#profils`) : « À chacun son espace. », onglets soulignés avec icônes, carte du profil (photographie, titre, présentation, bouton), liste « SERVICES ET FONCTIONNALITÉS » (icône, titre, description, →). Chaque ligne ouvre la fenêtre « Détail fonctionnalité » ;
  - **mobile et Web** (fond Blue Soft) : « Votre campus, où que vous soyez. », « Application mobile » et « Plateforme Web » ;
  - **accès** (`#acces`) : « Comment accéder aux services ? », trois colonnes « Vous êtes étudiant », « Vous faites partie d'une équipe », « Vous représentez une structure », avec les liens Rejoindre, Se connecter et Contacter le projet ;
  - **à propos** (fond Porcelain) : « Connecter. Apprendre. Réussir. » et le bouton « Consulter l'aide → » (`/faq`).
- **Textes** : les nouveaux textes de l'étape 5 (héros, repères, titres de sections, libellés d'accès) viennent de la maquette image fournie par le porteur. Ils sont donc considérés comme fournis par lui. Les fonctionnalités, présentations et boutons des profils restent ceux de la maquette PUB-02.
- **Choix de mise en page faits pour l'étape 5** :
  - icône par fonctionnalité (champ `icon` dans `features/profiles.ts`), prise dans la bibliothèque d'icônes Figma ;
  - photographie Étudiants : `living-campus-partager` (au lieu de `decouvrir`, désormais utilisée dans le héros) ;
  - les six fonctionnalités de chaque profil sont listées (la maquette image n'en montre que quatre), avec leurs badges « À venir » ;
  - phrase de condition des profils non affichée, comme sur la maquette image ;
  - icône « Plateforme Web » : `grid` (la bibliothèque n'a pas d'icône d'écran) ;
  - en-tête : la page courante est soulignée en Cobalt (`aria-current="page"`) sur toutes les pages. La couleur des autres liens (Cobalt sur la maquette validée, foncée sur la maquette image) n'est pas changée ;
  - pied de page partagé inchangé.
- Ancres : `usages` est supprimée. « Fonctionnalités » (en-tête) et le lien du pied de page mènent à `#profils` (`inPageSections.ts`).
- Sauvegarde de l'étape 4 : scratchpad `pub02-refonte-v4`.
- Vérifié à 1440 / 783 / 405 : aucun débordement horizontal, images chargées, titre du héros sur 2 lignes à 1440. Testés :
  - onglets au clic et au clavier ;
  - ouverture et fermeture de la fenêtre de détail, focus rendu ;
  - défilement des boutons du héros et du lien « Fonctionnalités » de l'en-tête ;
  - `aria-current` sur /fonctionnalites et /a-propos.
- **Version de l'étape 4 (bento, remplacée)** :
  - **héros centré** sur fond Porcelain avec halos Cobalt et Solar et trame de points estompée : badge « FONCTIONNALITÉS », « Un campus. *Des possibilités.* », chapeau, boutons arrondis « Explorer les fonctionnalités » et « Demander une démonstration » ;
  - **aperçu** : photographie du campus encadrée, avec trois fonctionnalités flottantes (profil Étudiants) ;
  - **raccourcis** Étudiants, Enseignants, Établissements et Entreprises, qui ouvrent l'onglet de l'explorateur ;
  - **grille bento** (3 colonnes sur desktop, 2 sur tablette, 1 sur mobile) :
    - les deux récits d'usage en tuiles photo ;
    - « Campus Connect, partout avec vous » ;
    - tuiles Cobalt « Application mobile » et Solar « Plateforme Web » ;
    - tuile liste des six fonctionnalités Étudiants (badges « À venir ») avec le lien « Voir les fonctionnalités » ;
  - **explorateur** : sélecteur segmenté avec les icônes de la bibliothèque Figma, panneau blanc, grille des fonctionnalités ;
  - **appel à l'action final** : panneau Cobalt « Comment accéder aux services ? », avec trois étapes sur tuiles translucides.
  - Animations discrètes : apparition du héros, flottement des aperçus, survol des tuiles. Toutes sont désactivées si l'utilisateur réduit les animations.
- **Inchangés** : tous les textes de la maquette (aucun texte nouveau ; le surtitre « FONCTIONNALITÉS » reprend le libellé de navigation) ; couleurs `--cc-*` ; photographies ; interactions (onglets avec flèches, Début et Fin ; fenêtre « Détail fonctionnalité » avec focus rendu au déclencheur) ; ancres `usages` et `profils`.
- **Retiré** : la section « À propos de CAMPUS CONNECT » et le composant `features/AboutCampusConnect` (cf. étape 2).
- Sauvegardes hors dépôt : scratchpad `pub02-avant-refonte` (version maquette), `pub02-refonte-v2` (étape 2), `pub02-refonte-v3` (étape 3) et `pub02-refonte-v4` (étape 4).
- Vérifié à 1440 / 768 / 390 : aucun débordement horizontal, images chargées. Testés : raccourcis et lien de la tuile vers les onglets, onglets au clavier, fenêtre de détail, défilement « Explorer les fonctionnalités ».
- **À valider par le porteur** : la nouvelle mise en page. La maquette Figma PUB-02 n'est pas modifiée : si la refonte est retenue, elle devient l'écart de référence jusqu'à une mise à jour de Figma par le porteur.

## F. Écrans d'accès ACC-01 → ACC-06, Web et mobile (2026-12-08)

Écrans réalisés à partir des maquettes validées :
- **Web** (`frontend-web/src/pages/auth/`, mise en page `layouts/AuthLayout`) : ACC-02 `/connexion`, ACC-03 `/verification`, ACC-04 `/mot-de-passe/oublie`, ACC-05 `/mot-de-passe/reinitialiser?token=`, ACC-06 `/espaces`.
- **Flutter** (`mobile/lib/features/auth/`) : ACC-01 `/m/demarrage` (nouvelle route initiale), ACC-02 `/m/connexion`, ACC-03 `/m/verification`, ACC-04 `/m/mot-de-passe/oublie`, ACC-05 `/m/mot-de-passe/reinitialiser?token=`, ACC-06 `/m/espaces`. L'écran technique `DevStatus` reste accessible sur `/`.

ACC-07 et les écrans suivants ne sont pas réalisés.

### 🟠 F1. Second facteur (MFA) non implémenté côté serveur (D02, D05)
ACC-03 ne s'affiche que si `POST /auth/login` répond `422` avec le code `MFA_REQUIRED`. Le backend n'exige encore aucun second facteur, donc l'écran n'est pas accessible en conditions réelles.
- Le renvoi du code rappelle `/auth/login` sans code.
- Les codes `…EXPIRED` affichent « Ce code a expiré ».
- Délais de renvoi : 3 s, puis 5 s après un quota atteint. Ce sont les valeurs de test de la fiche Figma ; un `Retry-After` serveur est prioritaire.
- Tout cela est à aligner quand la méthode et les délais réels seront arbitrés.

### 🟠 F2. Politique de mot de passe : 12 caractères (maquette) contre 8 (serveur)
ACC-05 applique la règle affichée par la maquette (« 12 caractères minimum »). Le serveur impose `min(8)`, lettres et chiffres. La fiche Figma dit « exemple de politique, à arbitrer » : décision D05 à prendre, puis aligner les deux côtés.

### 🟡 F3. « Identifiant » = adresse e-mail
Les maquettes parlent d'« identifiant », mais `POST /auth/login` et `/auth/password/reset-requests` n'acceptent qu'une adresse e-mail. Le champ garde le libellé de la maquette, avec un clavier e-mail sur mobile.

### 🟡 F4. Correspondance des erreurs serveur
| Écran | Réponse serveur | Affichage |
|---|---|---|
| ACC-02 | `INVALID_CREDENTIALS` (422), `ACCOUNT_SUSPENDED` (403), 401 | Message générique « Identifiant ou mot de passe incorrect. » (la maquette n'a pas d'état « compte suspendu ») |
| ACC-02 | 429 | État « limitation » avec le délai `Retry-After`, 60 s si absent |
| ACC-02 | Réseau ou 5xx | État « Réseau indisponible » |
| ACC-01 (mobile) | Erreur réseau | État hors ligne |
| ACC-01 (mobile) | 401 | Purge du jeton, puis ACC-02 |
| ACC-01 (mobile) | Autre erreur | ACC-02 |

### 🟡 F5. Lien de réinitialisation (ACC-05)
- Aucune route serveur ne vérifie un jeton avant la saisie : l'état « Vérification du lien » n'est pas affiché.
- Le format est contrôlé localement (64 caractères alphanumériques).
- `RESET_TOKEN_INVALID` ne distingue pas lien expiré, déjà utilisé ou invalide : un seul état, « Lien invalide », est affiché.
- Le lien de l'e-mail pointe vers le **Web**. `backend/app/Notifications/PasswordResetLink.php` construit désormais `…/mot-de-passe/reinitialiser?token=` (auparavant `/reinitialiser-mot-de-passe`), conformément à NAVIGATION.md.
- La route mobile existe, mais aucun lien d'application Android/iOS (App Links / Universal Links) n'est configuré, faute de domaine de production (B8).

### 🟡 F6. ACC-06 : données non fournies par l'API et états non réalisés
- **Campus** : le serveur ne fournit pas de campus, seulement « Établissement — Rôle ».
  - La ligne « Périmètre » des maquettes (« Campus Nord »…) n'est pas affichée pour les espaces locaux.
  - Web : « Périmètre central · Web » et « Entreprise · Web » sont repris de la maquette pour les espaces central et entreprise.
  - Mobile : aucune ligne de périmètre.
- **Photos** : celles de la maquette (portraits fictifs) sont associées au type d'espace : étudiant, enseignant, autres rôles locaux, central, entreprise. Sur mobile, la photo de l'en-tête est fixe, comme dans la maquette.
- **Mention omise** : « Contexte validé dans cette simulation. » n'est pas affichée.
- **États non réalisés** :
  - changement d'espace et brouillon : pas encore de shell ni de brouillon ;
  - « Rejoindre votre établissement » : l'API ne fournit pas l'éligibilité ;
  - message « La réponse précédente a été ignorée » : les réponses tardives sont ignorées sans message.
- **« Votre espace est prêt »** reste affiché : les tableaux de bord ne sont pas réalisés.
- **Mobile, état « Votre espace est sur le Web »** : il est affiché quand aucun espace natif n'existe et que `web_only_count > 0`. Le lien « Revenir aux espaces » est omis puisqu'il n'y a aucun espace natif.

### 🟡 F7. Liens vers des écrans non réalisés
- **Web**
  - « Besoin d'aide ? » mène à `/faq` (PUB-05) en attendant ACC-11. → Depuis le 2026-12-09 : ACC-11 `/aide` (Web) et `/m/aide` (mobile), §M.
  - « Demander un rattachement ↗ » mène à `/rattachement` (ACC-07, réalisé le 2026-12-08, §G).
- **Mobile**
  - « Se rattacher » mène à ACC-07 depuis le 2026-12-08, après connexion si nécessaire (§G).
  - « Besoin d'aide ? » (ACC-02) et « Accéder à la plateforme Web » (ACC-06) ouvrent le navigateur sur `WEB_BASE_URL` (`/faq`, `/`).
  - Ajouts pour ces liens :
    - variable `WEB_BASE_URL` dans `mobile/env/*.json` (prod : valeur provisoire `https://web.example.invalid`, B8) ;
    - dépendance `url_launcher` (gratuite, BSD, éditée par l'équipe Flutter) ;
    - `<queries>` http/https dans `AndroidManifest.xml` ;
    - tunnel `adb reverse tcp:5173` dans `scripts/start-mobile.ps1`.

### 🟡 F8. Adaptations de mise en page
- **Web**
  - Aucune maquette sous 1024 px (V5) : le panneau « Le savoir nous relie. » est masqué et la carte reste centrée.
  - OTP : pas d'anneau de focus autour du groupe ; la case active (bordure cobalt) signale le focus, comme dans la maquette.
- **Mobile — barre d'état et éléments système**
  - Les maquettes supposent une barre d'état de 42 px. Les positions suivent la hauteur réelle de la barre d'état du téléphone.
  - La maquette ACC-06 n'a pas de barre d'état : son en-tête est placé sous celle-ci.
  - L'heure « 9:41 » et l'indicateur d'accueil sont dessinés par le système, pas par l'application.
- **Mobile — cartes d'espace**
  - Au-delà de 3 espaces, les cartes passent à la ligne (la maquette n'en montre que 3).
- **Mobile — animations simplifiées**
  - Les raccords « Nexus Fold Reveal » (680 ms) et les images clés S12 du démarrage ne sont pas reproduits.
  - Le sceau apparaît en fondu et changement d'échelle.
  - Le chargement est une piste indéterminée.
  - Toutes les animations sont coupées si l'utilisateur réduit les animations.

### ⚪ F9. Tokens et couleurs
**Tokens ajoutés** (`observed`) :
| Token | Valeur | Usage |
|---|---|---|
| `color.border.control` | #A5B5C9 | Contour des boutons radio d'ACC-06 |
| `color.border.brandHalo` | #C8D9FC | Halo extérieur des sceaux |

**Couleurs de maquette rendues par le token le plus proche** :
| Élément | Maquette | Token |
|---|---|---|
| Case OTP remplie (mobile) | #A8C4FF | `borderOnBrand` #B8CDFA |
| Carte sélectionnée (mobile) | #F0F5FF | `surfaceBlueSoft` #EAF1FF |
| Séparateur ACC-06 | #E2E8F0 | `borderSubtle` |
| Bandeau d'erreur | #FFF0EF | `surfaceDangerSoft` #FFF1F2 |
| Bandeau d'avertissement | #FFF3DB | `surfaceSolarSoft` #FFF4DD |

Les icônes 21 px exportées de Figma gardent leur trait #53647C dans le fichier SVG.

### ⚪ F10. Vérifications effectuées
**Web — Playwright, 1440 / 1024 / 783 / 390 px**
- Sans session, contre l'API locale : ACC-02 (requis, incorrect, limitation), ACC-04 (réponse neutre) et ACC-05 (jeton inconnu → `RESET_TOKEN_INVALID`).
- Avec session, réponses API simulées dans le navigateur, sans aucune donnée insérée en base :
  - ACC-03 : tous les états, puis redirection vers ACC-06 ;
  - ACC-06 : choix, contrôle, prêt, autorisation expirée, espace unique, erreur, hors ligne, déconnexion.

**Flutter**
- `flutter analyze` ne signale aucune erreur.
- 19 tests de widgets réussis (`test/auth_screens_test.dart`, dépôt simulé).
- Captures 390 × 844 comparées aux exports Figma.
- APK debug compilé.
- **Non testé sur le téléphone** (non branché) : `.\scripts\start-mobile.ps1`.

**Effet de bord** : `npx prettier --write src` a reformaté (espaces uniquement) `Button.tsx`, `Accordion.tsx` et `PublicMenu.module.css`.

## G. Rattachement étudiant ACC-07 et suivi ACC-08, Web et mobile (2026-12-08)

Décision du porteur (2026-12-08) : le rattachement se fait **depuis un compte connecté**. L'identité du compte est réutilisée (état « existing »). « Se rattacher » depuis la connexion demande d'abord de se connecter, puis rouvre le parcours.
*Complétée le même jour par l'option C (§G1) : sans session, l'étape 1 crée le compte ; la connexion n'est demandée qu'une fois l'adresse confirmée.*

### 🟢 G1. Création de compte — décidée (option C), réalisée le 2026-12-08
*Constat initial (conservé)* :
- Les maquettes ACC-07 (« identity-filled », « Nom et prénom », « Adresse e-mail ») supposent qu'un nouvel étudiant saisit son identité.
- L'API n'avait aucune route de création de compte : `POST /auth/membership-requests` exige un compte connecté.
- Les champs d'identité étaient donc **en lecture seule** (valeurs du compte).
- Une invitation d'enseignant adressée à une personne sans compte ne pouvait pas être acceptée ; le référent d'un établissement devait déjà avoir un compte.

**Décisions du porteur (2026-12-08)** :
1. **Option C** : l'étudiant crée son compte dans le parcours ACC-07 ; toute personne invitée (enseignant, personnel, étudiant invité) active son compte depuis le lien d'invitation. Un nouveau compte n'a **aucun droit** tant que l'établissement ne l'a pas validé (demande de rattachement) ou que l'invitation n'est pas acceptée.
2. **Mot de passe choisi dans le lien e-mail** : le lien de confirmation (ou d'invitation) ouvre l'écran validé **ACC-05 « Nouveau mot de passe »**. Confirmer l'adresse et choisir le mot de passe ne font qu'une étape. Aucun écran nouveau ; ACC-07 reste identique à la maquette.

**Routes ajoutées (hors catalogue §12)** — toutes publiques, limitées par `throttle:public` :

| Route | Rôle |
|---|---|
| `POST /auth/register` `{first_name, last_name, email}` | Réponse **neutre** 202 dans tous les cas. Adresse inconnue : compte créé (statut actif, adresse non confirmée, secret aléatoire jamais communiqué : aucune connexion possible) + lien d'activation. Compte pas encore activé : nouveau lien, le nom est remplacé par la dernière saisie. Compte déjà activé : e-mail « votre compte existe déjà » (`AccountAlreadyExists`). Compte suspendu : rien. |
| `POST /auth/activate` `{token, password, password_confirmation, device_name?}` | Confirme l'adresse, enregistre le mot de passe, révoque toute session antérieure, **ouvre la session** (Web : cookie ; mobile : jeton). Réponse identique à `POST /auth/login`. Erreur `ACTIVATION_TOKEN_INVALID`. |
| `POST /auth/invitations/preview` `{institution_id, token}` | Établissement, adresse invitée, rôle, `account_exists`, expiration. Erreur `INVITATION_INVALID`. |
| `POST /auth/invitations/activate` `{institution_id, token, first_name, last_name, password, password_confirmation, device_name?}` | Personne invitée **sans compte** : compte créé (adresse confirmée, la possession du lien en fait foi), invitation acceptée, session ouverte, en une transaction. `ACCOUNT_EXISTS` (409) si un compte existe : se connecter puis accepter comme avant. |

- **Jeton d'activation** : signé (HMAC, clé applicative), lié au compte, à l'adresse et à l'empreinte du secret courant → **usage unique** (il devient invalide dès que le mot de passe est enregistré), valable 24 h. Un lien de confirmation d'adresse (`/confirmer-email`, autre usage) ne vaut pas activation.
- **Lien d'activation** : `{frontend_url}/activer-compte?token=…` (notification `AccountActivationLink`).
- **Invitation acceptée par une personne invitée sans compte** : la spécialité et le matricule professionnel saisis par l'établissement sont repris du journal `teacher.invited` (le profil ne pouvait pas être préparé faute de compte).
- **Code partagé** : `App\Domain\Access\SessionOpener` (ouverture de session, utilisée aussi par `POST /auth/login`, comportement inchangé) et `App\Domain\Access\InvitationAcceptance` (utilisée aussi par `POST /auth/membership-requests`).
- **Tests** : `RegistrationTest` (7 tests) — création sans droit, connexion impossible avant activation, activation native et Web, usage unique, jetons falsifiés ou expirés, réponse neutre (compte existant, compte suspendu), renvoi, invitation sans compte (profil enseignant repris), invitation vers un compte existant refusée. **71 tests serveur réussis.**

**Parcours** :
- **Web** :
  - `/rattachement` sans session : étape 1 saisissable (« Votre nom et prénom », « Votre adresse e-mail »), titres de la maquette (« Identité et contact » → « Coordonnées renseignées » → « Adresse à corriger »). Le bouton reste inactif tant que la saisie est incomplète (opacité des états vide et erreur de la maquette) ; l'adresse est signalée dès la saisie (après « @ ») ou en quittant le champ.
  - « Confirmer mon adresse » → `POST /auth/register` → « Confirmez votre e-mail ». « Renvoyer le lien » renvoie la même saisie.
  - Le lien ouvre `/activer-compte` = ACC-05 ; après validation, la session est ouverte et ACC-07 reprend sur « Adresse e-mail confirmée ». Dans l'onglet d'origine, « J'ai confirmé mon adresse » trouve la session (même navigateur) ; sinon « Adresse non confirmée ».
  - `/invitation` sans session : aperçu du lien. Compte existant → connexion puis acceptation (inchangé). Sans compte → étape 1 (adresse fixée par le lien, non modifiable ; « J'ai reçu une invitation » masqué) → « Invitation valide » → ACC-05 → espaces (ACC-06). Invitation invalide → « Invitation expirée ».
  - Avec session, le nom de l'établissement de l'invitation vient désormais de l'aperçu (et non plus de la liste publique).
- **Mobile** :
  - « Se rattacher » ouvre directement ACC-07 ; sans jeton, l'étape 1 est saisissable (mêmes règles que le Web).
  - Pas de liens d'application : le lien d'activation s'ouvre sur le Web (ACC-05). « J'ai confirmé mon adresse » mène alors à la connexion (avis « Connectez-vous pour demander votre rattachement. »), puis le parcours reprend sur « Identité du compte existant ».
  - Les liens d'invitation s'ouvrent sur le Web (inchangé).

**Écarts et points à valider** :
- **Champ unique « Nom et prénom »** : l'API attend prénom et nom séparés. La maquette affiche le prénom puis le nom (« Amani Démo ») : **premier mot = prénom, reste = nom**. Au moins deux mots sont exigés. Message ajouté (hors maquette) : « Renseignez votre nom et votre prénom. ». Un prénom composé sera mal découpé : correction par l'établissement (demande de correction ACC-09). **Ordre à valider.**
- **Lien invalide** (ACC-05, activation) : texte adapté « Ce lien ne permet pas d'activer le compte. Demandez un nouveau lien. » ; le bouton mène à ACC-07.
- **ACC-05 pour une invitation (Web)** : lien de retour « Retour à l'étape précédente » (vers « Invitation valide ») au lieu de « Retour à la connexion » ; pas de lien « Demander un nouveau lien ».
- **Usurpation de nom** : une personne peut créer un compte non activé au nom de l'adresse d'un tiers ; elle ne peut jamais l'activer (le lien part à l'adresse). Si le titulaire réel s'inscrit ensuite, sa saisie remplace le nom. Risque résiduel faible, consigné.
- **Invitation d'un référent d'établissement ou d'un étudiant** : aucune route ne crée ces invitations (seules les invitations d'enseignant existent). Les nouvelles routes acceptent **toute** invitation valide, quel que soit le rôle ; les écrans de création d'invitation restent à décider avec le catalogue.
- **Comptes centraux** : toujours créés par la commande `campus:bootstrap-central` (inchangé).
- **Mise en forme** : `vendor/bin/pint` a aussi réordonné les `use` de `ContextService.php` et `LocalScope.php` (style seul, aucun changement de comportement).

### 🟠 G2. Routes et données ajoutées côté serveur
- `GET /auth/membership-requests` (route secondaire hors catalogue) : demandes du compte connecté pour ACC-08.
  - Données renvoyées : référence, statut, établissement, dates, et motif en cas de refus.
  - Elles proviennent de `institution_users` et du journal d'audit (`membership.requested`, `approved`, `refused`, `invitation.accepted`).
  - Test : `AuthTest::test_applicant_can_follow_his_own_requests`.
- La référence affichée « RAT-AAAA-NNNN » est construite par le serveur à partir de l'identifiant. **Format à valider.**
- `GET /public/institutions` renvoie désormais `institution_id` (nécessaire pour la demande). `ServicesTest` est mis à jour.

### 🟠 G3. Justificatif : champ `evidence_required` absent de l'API
- L'étape 3 « Votre justificatif » n'apparaît que si l'établissement exige une pièce. L'API ne fournit pas encore cette information.
- Le parcours « sans pièce » s'applique donc toujours, jusqu'à l'ajout du champ.
- L'étape est réalisée et testée avec des réponses simulées :
  - dépôt par `POST /me/files` ;
  - 20 Mio au plus ;
  - types acceptés : pdf, jpg, jpeg, png, webp, docx, xlsx, pptx.
- Mobile : sélecteur natif `file_picker` (paquet gratuit, licence MIT), ajouté au projet le 2026-12-08.

### 🟠 G4. États non réalisés faute de support serveur
- ACC-08 « correction », « correction-locked », « correction-form/edited/sending/error », « resubmitted », « refresh-correction » : le modèle n'a **aucun statut « correction demandée »** (statuts existants : pending, active, refused, suspended).
- ACC-08 « help-handoff » (vers ACC-11) : ACC-11 n'est pas encore réalisé.
  - « Aide et assistance » et « Consulter l'aide » ouvrent la FAQ publique `/faq`.
  - → Depuis le 2026-12-09 : ils ouvrent ACC-11 (`/aide`, mobile `/m/aide`), §M.
  - Sur mobile, ce lien s'ouvre dans le navigateur.
- Statut **suspendu** :
  - ACC-08 affiche « Suivi indisponible » ;
  - à la soumission, le cas est traité comme « demande à examiner » ;
  - ACC-06 affiche « Aucun espace disponible » au lieu de « Rejoindre votre établissement ».

### 🟡 G5. Invitation nominative et confirmation d'adresse
- **Web** :
  - `/invitation?institution=&token=` mémorise le lien en mémoire seulement, puis retire le jeton de l'adresse et de l'historique.
  - L'acceptation passe par `POST /auth/membership-requests` avec `invitation_token`.
  - `INVITATION_INVALID` ou `EMAIL_MISMATCH` mènent à « Invitation expirée ».
  - `/confirmer-email?token=` confirme l'adresse.
- **Mobile** : pas de liens d'application. « J'ai reçu une invitation » affiche « Ouvrez votre lien nominatif reçu », et le lien s'ouvre sur le Web. Les états « invitation-valid / review / expired » sont donc réalisés sur le Web seulement.
- Carte « Invitation nominative » (Web) :
  - elle affiche le nom, l'établissement (pris dans la liste publique) et l'adresse e-mail ;
  - le matricule de la maquette n'est pas affiché, car le lien ne le transporte pas ;
  - introduction raccourcie : « Lien et identité confirmés. Vérifiez votre établissement. »

### 🟡 G6. Textes adaptés
- **Titres Web** : plusieurs titres de la maquette Web reprenaient la légende de l'état. Ils sont remplacés par des titres d'écran, par exemple « Récapitulatif · sans pièce » → « Vérifiez votre demande ». Le mobile garde les titres de sa maquette.
- **« Pièce sélectionnée · exemple fictif »** devient « Pièce sélectionnée ».
- **Avis sur la connexion** (texte ajouté) : « Connectez-vous pour demander votre rattachement. » (affiché aussi après l'activation sur mobile, §G1).
- **Bouton « Quitter »** :
  - Web : il mène à la connexion, qui redirige vers les espaces si la session est valide.
  - Mobile : il mène directement à ACC-06, car le compte est connecté.
- **« Retour à la connexion »** (demande à examiner, mobile) : il déconnecte avant d'afficher ACC-02, comme dans ACC-06.
- **ACC-06 « eligible »** :
  - le lien secondaire est « Retour à la connexion » au lieu de « Revenir aux espaces », car il n'y a aucun espace ;
  - le panneau Web est plus compact que la maquette.
- **Recherche sans résultat (Web)** : « Modifier la recherche » est légèrement plus haut que dans la maquette.

### ⚪ G7. Tokens et corrections techniques
- **Couleurs observées** ajoutées à `tokens.json` (statut « observed ») :
  - surfaces : `surface.statusPending`, `surface.statusRefused`, `surface.statusActive` ;
  - bordures : `border.timelineIdle`, `border.upload`, `border.fieldSoft`, `border.progressOnBrand`, `border.actionsDivider` (#E2E8F0).
- **`toApiError` (Web)** : il conserve désormais le code métier des réponses 409, 429 et 503. Avant, « demande déjà en cours » n'était pas reconnu.
- **Fins de ligne** : les fichiers modifiés par script sous Windows ont été remis en fins de ligne LF.

### ⚪ G8. Vérifications effectuées
- **Web** : vérifié avec Playwright et des réponses API simulées, sans donnée en base.
  - ACC-07 : tous les états réalisés.
  - ACC-08 : en attente, actualisation, refusé, actif, contrôle d'accès, erreur d'accès, hors ligne, indisponible.
  - ACC-06 : « eligible ».
  - `tsc`, ESLint et Prettier ne signalent aucune erreur.
- **Serveur** : 21 tests réussis sur `AuthTest` et `ServicesTest`.
- **Flutter** :
  - `flutter analyze` ne signale aucune erreur ;
  - 29 tests de widgets réussis (dépôt simulé), dont 12 nouveaux pour ACC-06 « eligible », ACC-07 et ACC-08 ;
  - captures 390 × 844 comparées aux exports Figma ;
  - APK debug compilé avec la nouvelle dépendance `file_picker` ;
  - **non testé sur le téléphone**.

## H. Profil et sécurité du compte ACC-09, Web et mobile (2026-12-08)

Décision du porteur (2026-12-08) : ajouter les routes serveur manquantes (routes secondaires hors catalogue, testées), puis réaliser tous les états d'ACC-09.

### 🟠 H1. Routes secondaires ajoutées côté serveur (hors catalogue)
- `GET /me/profile` : identité du compte (prénom, nom, e-mail, e-mail confirmé, téléphone, photo en URL signée temporaire).
- `PATCH /me/profile` : seuls l'e-mail et le téléphone sont modifiables (cahier ACC-09 « contacts autorisés »). Le nom reste verrouillé, car il est géré par l'établissement.
  - Une nouvelle adresse e-mail perd son statut « confirmée » et reçoit un lien de confirmation (`VerifyEmailLink`).
  - Un changement de contact ne modifie aucun droit (cahier ACC-09). Audit `account.profile_updated`.
- `PUT /me/avatar {file_id}` et `DELETE /me/avatar` : photo choisie parmi les fichiers du compte (`POST /me/files`), propres et au format JPEG, PNG ou WebP (`AVATAR_TYPE` sinon).
- `GET /me/memberships` : rattachements actifs en lecture seule.
  - Référence masquée « •••• XXXX » (matricule ou référence professionnelle).
  - Formation « Niveau · Filière » pour un étudiant inscrit, spécialité pour un enseignant, libellés des rôles.
- Migration ajoutée à la main : `users.avatar_file_id` (clé étrangère vers `files`, mise à nul à la suppression). **Écart avec le MLD**, à valider. Migration appliquée aux bases `campus_connect_dev` et `campus_connect_test`.
- Tests : `ProfileTest` (3 tests). Suite complète : 64 tests réussis, 1 367 assertions.

### 🟠 H2. Données de la maquette non fournies
- **« Présentation » de l'enseignant** (bloc professionnel conditionnel) : aucune colonne en base. Elle n'est pas affichée. La spécialité vient de `teachers.speciality`.
- **Correction administrative** : aucune route dédiée. La demande passe par le support existant (`POST /support/tickets`), avec la catégorie `other` et l'objet « Correction administrative · <information> ». L'établissement concerné est joint quand il y en a un seul.
  - Liste « Information concernée » limitée aux données affichées : nom complet, établissement, référence ou matricule, formation, rôle attribué.
- **Préférences (aperçu)** : le serveur gère les préférences par type d'événement et par canal (`push`, `email`), sans notion de catégorie. Regroupement retenu pour l'aperçu, **à valider** :
  - « Activités et échéances » : séances, supports, notes, assiduité, jurys, contrats pédagogiques ;
  - « Suivi des demandes » : rattachement, demandes administratives, support, justificatifs, documents, candidatures ;
  - « Annonces institutionnelles » : annonces, événements, communauté, messages ;
  - « Par e-mail » active ou coupe le canal `email` des catégories actives. « Dans l'application » et « Sécurité du compte » restent obligatoires et ne sont pas modifiables.
  - La gestion complète relève d'ACC-13.
  - Web : la matrice de la maquette garde ses trois colonnes. **Correspondance à valider** :
    - « Dans l'application » = canal `push` de la catégorie, la notification interne restant toujours conservée par le serveur ;
    - « E-mail » = canal `email` de la catégorie ;
    - l'interrupteur « Notifications par e-mail » coupe le canal `email` de toutes les catégories. Quand il est coupé, la colonne « E-mail » est grisée, comme dans la maquette « prefdirty ».
- **Spécialité de l'enseignant (Web)** : la maquette la montre comme un champ modifiable, mais aucune route ne permet de la modifier. Elle est affichée en lecture seule (« Protégé »), comme sur le mobile. La « Présentation » n'est pas affichée (voir plus haut).

### 🟡 H3. Textes de prototype remplacés
Certains textes des overlays décrivaient la simulation Figma. Ils sont remplacés par des textes réels :
- « Les données de démonstration ont été enregistrées dans le prototype. » → « Vos coordonnées ont été mises à jour. » (et, si l'e-mail change : « Confirmez votre nouvelle adresse avec le lien reçu par e-mail. ») ;
- « Choisissez une photo. Cette action est simulée dans Figma. » → « Choisissez une photo JPEG, PNG ou WebP. » ;
- « La sélection est simulée dans le prototype. » → « Votre photo de profil a été mise à jour. » ;
- « Transmission simulée ; le service habilité examine la demande. » → « Votre demande a été transmise au service habilité. » ;
- « Aperçu interactif. La gestion complète est prévue dans ACC-13. » → « Vos choix ont été enregistrés. La gestion complète est prévue dans ACC-13. » ;
- le lien « Simuler une erreur réseau » n'est pas repris : l'overlay « Enregistrement impossible » s'affiche quand l'envoi échoue réellement.
- Web : « Choisir une photo (simulation) » → « Choisir une photo » (sélecteur de fichier réel) ; « Votre demande de correction a été enregistrée dans ce prototype. » → « Votre demande de correction a été transmise au service habilité. » ; les liens « Simuler une erreur réseau » et « Simuler un échec réseau » (ACC-09 et ACC-10) ne sont pas repris.
- États sans maquette, rédigés à partir des textes existants : chargement (« Chargement de votre compte… »), connexion indisponible avec « Réessayer », photo refusée (« Choisissez une image JPEG, PNG ou WebP de 20 Mo au plus. »), échec de déconnexion Web (« Déconnexion non confirmée. Vérifiez votre connexion, puis réessayez. »), échec d'envoi de la correction, erreurs de saisie sous les champs (messages du serveur quand il en fournit).
- Mobile : les overlays Figma sont des cadres centrés sans fond (« CENTER », pas de voile), mais ils portent une poignée. Ils sont donc réalisés en feuilles basses, sans voile.
- Boutons « Enregistrer » toujours actifs, comme dans les maquettes (profil, préférences). Seul « Envoyer la demande » (correction) reste inactif tant que les deux champs obligatoires ne sont pas remplis.

### 🟡 H4. Accès à ACC-09
- Le menu du compte des shells (topbar Web, « Plus › Mon compte » mobile) n'est pas encore réalisé. ACC-09 est donc ouvert par son adresse : `/compte` (Web), `/m/compte` (mobile).
- « Appareils et sessions » mène à ACC-10 et « Mot de passe » à ACC-04 (récupération), comme dans la maquette.
- Web : une saisie non enregistrée déclenche le dialogue « Modifications non enregistrées » pour tout changement d'onglet ou de page (y compris le bouton Retour du navigateur), et l'alerte native du navigateur à la fermeture de l'onglet.

### 🟠 H5. ACC-10 Appareils et sessions, Web et mobile
- **Aucune route de révocation globale** côté serveur. « Déconnecter toutes les sessions » révoque chaque session distante (`DELETE /auth/sessions/{id}`), puis ferme la session actuelle (`POST /auth/logout`).
  - Si une révocation distante échoue alors que la session actuelle est fermée, l'overlay « Déconnexion locale uniquement » s'affiche, puis « Revenir à la connexion ».
  - Web : si la fermeture de la session actuelle échoue (réseau), le cookie de session reste valide. L'overlay « Révocation non confirmée » s'affiche alors, avec « Revenir à la liste ». « Déconnexion locale uniquement » serait inexact sur le Web.
- Nom de l'appareil : l'application mobile envoie `device_name` à la connexion (« Fabricant modèle » sous Android, modèle sous iOS, via `device_info_plus`). Les sessions Web affichent leur agent utilisateur réduit à « Navigateur · Système » (ex. « Chrome · Windows »).
- Texte de l'overlay « Déconnecter cet appareil ? » conservé tel quel sur le Web (« … les secrets locaux seront effacés »), comme dans la maquette Web.
- Overlays Web : cadres 560 × 320 centrés sans voile, comme dans le prototype (`overlayBackground` NONE).
- Accès : `/compte/sessions` (Web, bouton « Gérer les sessions » d'ACC-09) et `/m/compte/sessions` (mobile).

### ⚪ H6. Tokens observés ajoutés (`design-tokens/tokens.json`, statut `observed`)
- Surfaces : `surface.dangerAction` #FFF5F5, `surface.successBadge` #EAF8EF, `surface.successBanner` #F0FDF4, `surface.warningIcon` #FFF7ED.
- Bordures : `border.fieldError` #DC2626, `border.avatarRing` #D9E4FE, `border.sheet` #D9E3F0, `border.dangerAction` #FECACA, `border.successBanner` #BBF7D0 (bandeaux de réussite Web), `border.dangerZone` #E6B4B4 (zone « Déconnexion » Web).
- Icônes Web ajoutées à `components/ui/Icon.tsx` depuis les SVG exportés : `help`, `logout`, `bell`. Pictogrammes d'ACC-10 copiés tels quels dans `frontend-web/src/assets/account/`.

### ⚪ H7. Vérifications effectuées
- Mobile : `flutter analyze` sans remarque, `flutter test` 53 tests réussis (22 pour ACC-09 et ACC-10). Captures comparées aux maquettes, écart d'environ 2 px au plus.
- APK de débogage construit avec le nouveau greffon `device_info_plus` (`flutter build apk --debug`, réussi). Pas encore essayé sur le téléphone.
- Web : `tsc -b` et `eslint` sans erreur. Parcours vérifiés dans le navigateur à 1440 × 900, avec des réponses d'API simulées (`page.route`, aucune donnée en base) :
  - ACC-09 : enregistrement, échec, validation, abandon (onglets et Annuler), photo, sécurité et déconnexion, correction (envoi du ticket), préférences (38 préférences envoyées), variantes enseignant et étudiant ;
  - ACC-10 : révocation individuelle jusqu'à « Aucune autre session active », échec réseau, déconnexion globale avec échec distant partiel, déconnexion de cet appareil, session expirée (retour à la connexion puis à `/compte/sessions`).
- Captures Web superposées aux PNG Figma : alignées au pixel près, sauf l'overlay photo (4 px plus bas, dialogue centré).

## I. Accès indisponible ACC-14, Web et mobile (2026-12-08)

Maquettes : Web `54655:13036` revoked, `54655:13076` suspended, `54655:13116` expired, `54655:13154` none ; mobile `54655:5742` web-only, `54655:5788` revoked, `54655:5834` suspended, `54655:5880` expired, `54655:5924` none.

### 🟠 I1. Code serveur ajouté : `CONTEXT_SUSPENDED`
- Avant, un espace suspendu (rattachement ou établissement suspendu) renvoyait `CONTEXT_REVOKED` ou `CONTEXT_REQUIRED`. Or la maquette distingue « Espace indisponible » (suspendu) et « Cet accès n'est plus disponible » (droits modifiés).
- `ContextService::resolve` signale désormais un contexte suspendu. Le middleware `ResolveActiveContext` répond 403 `CONTEXT_SUSPENDED` (« Cet espace est actuellement suspendu. Choisissez un autre espace. »). Le contexte est oublié comme pour une révocation, et l'appel suivant reçoit `CONTEXT_REQUIRED`.
- Test : `AuthTest::test_suspended_space_is_reported_as_suspended`. `AuthTest` : 18 tests réussis.

### 🟡 I2. Déclenchement
| Motif | Web | Mobile |
|---|---|---|
| `revoked` | 403 `CONTEXT_REVOKED` (intercepteur de `services/http/client.ts`) | 403 `CONTEXT_REVOKED` (`AccessLossSignal`, écouté par `lib/app/app.dart`) |
| `suspended` | 403 `CONTEXT_SUSPENDED` | 403 `CONTEXT_SUSPENDED` |
| `expired` | 401 en cours d'utilisation des pages du compte (session déjà ouverte) ; un 401 au premier chargement mène toujours à la connexion | 401 sur les écrans du compte (`sessionLost`, la session locale est purgée) |
| `web-only` | sans objet | 403 `WEB_ONLY` (route contextuelle réservée au Web, RG-18) |
| `none` | aucun déclencheur actuel | aucun déclencheur actuel |

- Mobile : le même signal (`InterruptionSignal`, ex-`AccessLossSignal`) transmet aussi les 503 d'ACC-15 (§J).
- `none` : ACC-06 a déjà ses propres états « aucun espace » et « Web uniquement », issus de ses maquettes. L'état `none` d'ACC-14 n'est donc ouvert que par son adresse. Il sera relié quand les espaces (shells) des rôles existeront.
- `CONTEXT_FORBIDDEN` (choix d'un espace refusé dans ACC-06) garde l'état « autorisation expirée » d'ACC-06.
- Les shells des rôles n'étant pas encore réalisés, aucune route contextuelle n'est appelée aujourd'hui par les clients. Les déclencheurs `revoked`, `suspended` et `web-only` sont en place et testés (intercepteur, signal), mais ne se produiront qu'avec ces shells.

### 🟡 I3. Actions
- « Revenir aux espaces disponibles » → ACC-06 (`/espaces`, `/m/espaces`), qui relit la liste du serveur.
- « Retour à la connexion » → déconnexion (révocation du jeton ou fermeture de la session Web), puis ACC-02.
- « Se reconnecter » (expiré) → ACC-02. La session est déjà perdue : aucun appel serveur, purge locale seulement (mobile). Web : l'adresse d'origine est conservée pour y revenir après la connexion.
- « Ouvrir CAMPUS CONNECT Web » (mobile) → navigateur externe sur la racine de la plateforme Web (`WEB_BASE_URL`).
- Pied de page Web « CAMPUS CONNECT · Accès sécurisé » et « Connecter. Apprendre. Réussir. », comme dans la maquette.

### ⚪ I4. Composants et ressources
- Web : `pages/status/StatusPage.tsx` (gabarit des pages d'état, variantes `access` pour ACC-14 et `service` prévue pour ACC-15) et `pages/status/AccessUnavailablePage.tsx`. Pictogrammes exportés copiés tels quels dans `frontend-web/src/assets/access/`.
- Mobile : `features/auth/presentation/access_unavailable_screen.dart`, `core/network/access_loss.dart`. Pictogrammes dans `mobile/assets/access/` (déclarés dans `pubspec.yaml`).

### ⚪ I5. Vérifications effectuées
- Web : `tsc -b` et `eslint` sans erreur. Les 4 états ont été vérifiés dans le navigateur à 1440 × 900 avec des réponses d'API simulées (`page.route`). La déconnexion est bien appelée. Les captures superposées aux PNG Figma (revoked, expired) sont alignées.
- Mobile : `flutter analyze` sans remarque ; `flutter test` des écrans ACC-14 et du compte : 33 tests réussis. Ils couvrent :
  - les 5 états ;
  - les actions ;
  - le signal du client HTTP (seuls les codes de perte d'accès sont publiés) ;
  - l'ouverture d'ACC-14 par l'application sur signal.
- Captures mobiles comparées aux maquettes : identiques à l'œil.

## J. Maintenance, réseau et reprise ACC-15, Web et mobile (2026-12-08)

Maquettes : Web `54659:13390` (maintenance 13438, outage 13478, offline 13518, cached 13558, checking 13399, failed 13615, restored 13655, pending 13695) ; mobile `54659:5840` (maintenance 5893, outage 5939, offline 5985, cached 6031, checking 5848, failed 6077, restored 6123, pending 6169).

### 🟠 J1. Code serveur ajouté : `MAINTENANCE`
- En mode maintenance (`php artisan down`), toute réponse 503 de l'API porte le code `MAINTENANCE` (« Maintenance en cours. Réessayez après son rétablissement. ») au lieu de `SERVICE_UNAVAILABLE`. Les clients distinguent ainsi « Maintenance en cours » de « Service temporairement indisponible ».
- Test : `HealthTest::test_maintenance_mode_is_reported_as_maintenance`. Il utilise le pilote de maintenance « cache » en mémoire : le fichier `storage/framework/down` du serveur de dev n'est pas touché.

### 🟡 J2. Déclenchement et reprise
- Toute réponse 503 ouvre ACC-15 (Web : intercepteur de `services/http/client.ts` ; mobile : `InterruptionSignal` écouté par `lib/app/app.dart`). La page d'origine est passée dans `retour`. Un 503 reçu sur ACC-15 même ne relance pas la navigation.
- « Réessayer » lance **une seule** vérification `GET /health` (état « checking »), sans réessai automatique (cahier : « pas de boucle de réessai »). Résultats :
  - 200 → « restored » ;
  - 503 `MAINTENANCE` → « maintenance » ;
  - autre erreur → « failed » ;
  - aucune réponse → « offline ».
- « Revenir à ma page » ramène à `retour`, limité aux chemins internes. Sinon : `/` (Web) ou `/m/demarrage` (mobile). Pas de redirection ouverte, vérifié.
- « offline » n'est atteint qu'après une vérification sans réponse. Les pages gardent leurs propres états « connexion indisponible » (maquettes de chaque écran) : une simple erreur réseau ne mène pas à ACC-15.
- « Aide » : ACC-11 n'est pas encore réalisé. Le lien mène à l'aide publique PUB-05 (`/faq`, ouverte dans le navigateur sur mobile). → Depuis le 2026-12-09 : ACC-11 (`/aide`, mobile `/m/aide` dans l'application), §M. Si le serveur ne répond pas, ACC-11 affiche son état « Centre indisponible ».

### 🟠 J3. Données de la maquette remplacées
- « Service concerné · Notifications · maintenance » : l'API ne dit pas quel module est touché (le mode maintenance concerne toute la plateforme). Valeur affichée : « CAMPUS CONNECT · maintenance / indisponible / disponible ». Ce choix est **à valider** ; il sera affiné quand les incidents (F-CEN-03) et les annonces de maintenance (F-CEN-04) seront exposés aux clients.
- « Dernière actualisation · 5 déc. 2026, 22:00 (démo) » → date et heure réelles de la dernière vérification (heure locale de l'appareil).
- « La connexion et les autorisations ont été vérifiées dans ce scénario. » → « La connexion a été vérifiée. Vous pouvez revenir à votre page. ». La vérification ne contrôle que la disponibilité ; les autorisations sont revérifiées par la page de destination.
- « Choisir le résultat de simulation » (overlay de simulation) n'est pas repris. Pendant la vérification, seul « Aide » reste affiché, sous la progression.

### 🟠 J4. États non réalisés
- **« cached »** (bandeau hors ligne et « données déjà disponibles ») et **« pending »** (« Synchronisation en attente · 1 opération ») : les clients n'ont ni cache local des données, ni file d'opérations hors ligne. Ces deux états ne sont pas réalisés, et les données « (démo) » de la maquette ne sont pas affichées. À reprendre quand le mode hors ligne sera spécifié.

### ⚪ J5. Composants et ressources
- Web : `pages/status/ServiceUnavailablePage.tsx`, gabarit `StatusPage` (variante `service`, repère vert `status-success`, progression). Pictogrammes exportés copiés tels quels : `pictogramme-moniteur`, `-alerte`, `-telephone`, `-reprise` (`frontend-web/src/assets/access/`, `mobile/assets/access/`).
- Mobile : `features/auth/presentation/service_unavailable_screen.dart`, `core/network/service_health.dart`, `core/network/interruption_signal.dart`.

### ⚪ J6. Vérifications effectuées
- Backend : `HealthTest` 4 tests réussis.
- Web : `tsc -b` et `eslint` sans erreur. Parcours vérifié dans le navigateur à 1440 × 900, avec des réponses simulées (`page.route`) :
  - maintenance → checking → failed → offline → maintenance → restored → retour à la page d'origine ;
  - 503 reçu sur `/etablissements` → ACC-15 avec `retour=/etablissements` ;
  - `retour` externe ignoré.
  - Captures superposées aux PNG Figma : alignées (progression recalée de 8 px).
- Mobile : `flutter analyze` sans remarque ; `flutter test` ACC-14 et ACC-15 : 16 tests réussis (états, tentative unique, reprise, retour externe ignoré, ouverture sur signal 503 sans boucle). Captures comparées aux maquettes : écart d'environ 2 px.


## K. Notifications et préférences ACC-13, Web et mobile (2026-12-08)

Maquettes : Web `54632:13352` (all-0 13367, unread-3 13922, prefs 14012, prefsBlocked 14080, overlays unavailable / permission / saved) ; mobile `54632:5523` (all-0), `54632:6148` (unread-3), `54632:6252` (prefs), `54632:6322` (prefsBlocked), panneaux `54632:6392` (unavailable), `6398` (permission), `6408` (saved).

### 🟠 K1. Route serveur ajoutée : `POST /me/notifications/read-all`
- « Tout marquer comme lu » de la maquette n'avait pas de route. Ajout : `POST /api/v1/me/notifications/read-all` (`NotificationController@readAll`), réponse `{ marked, unread_count: 0 }`. Seules les notifications de l'utilisateur connecté sont touchées.
- Test : `ServicesTest` (assertions read-all). Même principe que les routes secondaires d'ACC-09 (§H1).

### 🟠 K2. Titres et extraits rédigés par type, à valider
- Une notification ne porte que son type (`kind`) et sa cible : aucun contenu privé n'est stocké (cahier : « pas de détail de note »). Le titre, l'extrait et l'icône sont donc des libellés génériques par type, rédigés à partir des exemples de la maquette (« Réponse à votre ticket / L'assistance a répondu à votre demande. », « Nouvelle ressource disponible / Une ressource a été publiée dans votre espace. »).
- Les autres libellés (notes publiées, rattachement traité, annonce, etc.) sont **à valider**. Ils sont identiques sur le Web (`services/api/notifications.ts`) et le mobile (`features/notifications/data/notifications_repository.dart`).
- « Activité de sécurité / Une session de votre compte a été enregistrée. » (exemple de la maquette) : le serveur n'émet aucune notification de ce type. Rien n'est affiché à ce titre.

### 🟠 K3. Cibles ouvrables
- Une ligne s'ouvre quand sa cible a un écran client : ticket d'assistance (ACC-12) et demande de rattachement (ACC-08). La notification est alors marquée lue.
- Les autres cibles (ressources, notes, annonces…) relèvent des espaces des rôles, pas encore réalisés : la ligne reste affichée mais n'est pas ouvrable.
- Droit retiré (établissement sans rattachement actif, champ `available: false` du serveur) : panneau « Ressource indisponible » de la maquette.

### 🟠 K4. Textes de démonstration remplacés
- « Simulation des réglages » (panneau permission) et « Confirmation simulée » (panneau saved) : supprimés des textes.
- « Simuler l'autorisation » / « Simuler le refus » : remplacés par l'autorisation réelle.
  - Web : API `Notification` du navigateur. « Demander l'autorisation » n'apparaît que si le navigateur n'a pas encore répondu ; sinon, le texte indique que l'autorisation se modifie dans les réglages du navigateur. Navigateur sans notifications : push verrouillé.
  - Mobile : paquet `permission_handler` (MIT, gratuit), permission Android `POST_NOTIFICATIONS` ajoutée au manifeste. « Demander l'autorisation » si la demande système est possible, sinon « Ouvrir les réglages de l'appareil ». L'état est relu au retour dans l'application.
- État vide de l'onglet « Toutes » (« Aucune notification / Vos alertes apparaîtront ici. ») et échec du chargement (« Connexion indisponible ») : pas de maquette, mêmes gabarits que « Vous êtes à jour ».

### 🟡 K5. Catégories et canaux
- Les trois catégories reprennent les types de l'aperçu d'ACC-09 (§H2), avec les descriptions d'ACC-13 (« Planning, ressources et rappels », « Assistance et démarches », « Informations et événements »).
- Une catégorie est « push actif » si tous ses types le sont, « e-mail actif » si l'un d'eux l'est. L'enregistrement écrit chaque type des deux canaux.
- Push refusé par le système : les interrupteurs push sont verrouillés (maquette prefsBlocked) ; les préférences serveur sont conservées.
- Le serveur n’a pas encore de fournisseur push ni e-mail : les préférences sont enregistrées, mais les livraisons externes sont enregistrées `skipped` (§D). La notification interne est toujours créée.

### ⚪ K6. Ressource de couleur ajoutée
- `border.toggleOff` #9CAABD (statut `observed`, piste des interrupteurs inactifs de la maquette) → `--cc-color-border-toggle-off`, `NexusColors.borderToggleOff`.

### ⚪ K7. Composants et ressources
- Web : `pages/notifications/` (`NotificationsPage`, `NotificationPreferencesPage`, `ui.tsx`, `notifications.module.css`), `services/api/notifications.ts`.
- Mobile : `features/notifications/` (`notifications_screen.dart`, `notification_preferences_screen.dart`, `notifications_ui.dart`, `data/notifications_repository.dart`).
- Icônes exportées copiées telles quelles : `retour`, `message`, `livre`, `bouclier`, `cloche`, `cadenas`, `a-jour` (`frontend-web/src/assets/notifications/`, `mobile/assets/notifications/`).
- Accès : la cloche de l'App Bar des espaces (pas encore réalisés) mènera à ACC-13. En attendant, l'écran est atteint par son adresse.

### ⚪ K8. Vérifications effectuées
- Backend : `ServicesTest` réussi (read-all).
- Web : `tsc`, `eslint`, `prettier` sans erreur. Parcours vérifié dans le navigateur avec réponses simulées (`page.route`) : marquer lue, tout marquer, notifications antérieures, préférences enregistrées, autorisation, push refusé, ouverture d'une cible. Captures superposées aux PNG Figma : alignées.
- Mobile : `flutter analyze` sans remarque ; `test/notifications_test.dart` : 10 tests réussis (groupes, marquer lue, tout marquer, onglet Non lues, ressource indisponible, cible ouverte, curseur, échecs, session expirée, préférences, autorisation demandée, push refusé). Captures comparées aux maquettes : écart ≤ 1 px.

## L. Mes tickets et nouvelle demande ACC-12, Web et mobile (2026-12-09)

Maquettes : Web `54624:13304` (all 13317, detail-0 13406, replyError 13540, sent 13611, detail-2 13744, new 16283, sendError 16621, success 16723, overlays category 16691, discard 16707, close 16775) ; mobile `54624:5240`.

### 🟠 L1. Compléments serveur (`SupportController`)
- `GET /support/tickets?status=` accepte une liste séparée par des virgules (`pending,escalated,resolved`) ; une valeur inconnue répond 422.
- Chaque ticket porte `institution_name` (contexte affiché dans la liste, le détail et le formulaire).
- Chaque échange du détail porte `mine` (`true` si l'auteur est l'utilisateur connecté) : distingue « Vous » de « Assistance CAMPUS CONNECT » sans exposer l'identité de l'agent.
- `POST /support/tickets/{id}/events` : `body` devient facultatif quand `status=closed` (clôture sans message, comme la maquette). Après clôture, toute réponse est refusée (403).
- Tests : `ServicesTest` (filtre multiple, statut inconnu, `mine`, `institution_name`, clôture sans message, réponse refusée après clôture).

### 🟠 L2. Filtres et statuts
- Onglets de la maquette : Tous, Ouverts, En cours, Clôturés. Correspondance retenue : Ouverts = `open` ; En cours = `pending`, `escalated`, `resolved` ; Clôturés = `closed`. **À valider** : `resolved` (résolu mais non clôturé) est affiché « En cours » parce que la maquette n'a pas de badge « Résolu ».
- Le filtre est conservé dans l'adresse (`?filtre=`) et au retour depuis un ticket.

### 🟠 L3. Catégories rédigées, à valider
- La maquette ne montre qu'une catégorie (« Assistance technique ») avec le texte « Catégorie de démonstration. ». Le serveur accepte `access`, `technical`, `functional`, `security`, `other`. Libellés retenus : « Compte et connexion », « Assistance technique », « Utilisation de la plateforme », « Sécurité du compte », « Autre demande ». « Assistance technique » et « Compte et connexion » viennent de la maquette (formulaire et liste) ; les trois autres sont **à valider**.
- Le texte « Catégorie de démonstration. » est supprimé : le panneau liste les cinq catégories.

### 🟠 L4. Simulations de la maquette remplacées
- Panneau « upload » : remplacé par le sélecteur de fichiers du système. Formats acceptés : ceux du serveur (`/me/files` : PDF, JPG, PNG, WEBP, DOCX, XLSX, PPTX, TXT, CSV), 20 Mo au plus. Refus : « Fichier refusé : format non autorisé. » (ou taille).
- Panneaux « sendChoice » et « replySend » (choix réussite / échec simulés) : supprimés, l'envoi est réel. L'échec réel affiche les états sendError / replyError de la maquette ; le texte saisi est conservé. « Réessayer » renvoie la même clé d'idempotence (pas de doublon).
- Le ticket « Ouvert » de la maquette porte la mention « Aucune action… dans cet exemple » : artefact de démonstration. Un ticket ouvert ou en cours permet de répondre et de clôturer ; un ticket clôturé est en lecture seule.

### 🟡 L5. Choix de présentation
- Contexte du ticket : établissement de l'espace actif (`institution_id` envoyé) ; sans établissement, « CAMPUS CONNECT ».
- Auteur des réponses de l'assistance : « Assistance CAMPUS CONNECT ». Les événements sans texte (clôture) ne sont pas affichés dans le fil.
- Détail : comme sur la maquette, les actions sont ancrées en bas de la colonne (y 728) avec un emplacement réservé au message d'erreur (pas de décalage quand il apparaît). Quand le fil s'allonge (maquette « sent », 3 échanges), la zone de réponse suit le fil et la page défile.
- Après « Confirmer la clôture » : retour à la liste (maquettes allAfterClose Web `54624:15623` et mobile `54624:6645`), filtre d'origine conservé ; le ticket y apparaît « Clôturé ».
- Mobile : les échanges font au moins 104 px (maquette detail-0). La maquette « sent » (3 échanges) les réduit à 84 px pour tout faire tenir ; ici le fil défile.
- Mobile : le contexte vient de `GET /auth/me` (`context.label`, `institution_id`), la session mobile ne le conservant pas.
- États sans maquette : liste vide (« Aucun ticket »), échec du chargement, ticket introuvable, rédigés sur les gabarits existants.

### ⚪ L6. Ressources ajoutées
- Tokens `observed` : `surface.progressSoft` #E8EFFF et `status.progressText` #1D4ED8 (badge « En cours »), tailles de police 10,5 et 11,5.
- Icônes exportées copiées telles quelles : `fleche`, `alerte`, `trombone`, `demande-envoyee`, `retour`, `tuile-message`, `avatar-vous`, `avatar-assistance` (`frontend-web/src/assets/support/`, `mobile/assets/support/`).
- Web : `pages/support/` (`TicketsPage`, `TicketPage`, `NewTicketPage`, `SupportShell`, `support.module.css`), `services/api/support.ts`.
- Mobile : `features/support/` (`tickets_screen.dart`, `ticket_screen.dart`, `new_ticket_screen.dart`, `support_ui.dart`, `data/support_repository.dart`) ; panneaux sur le gabarit d'ACC-13 (`showNotificationSheet`). `ApiClient.postJson` accepte désormais des en-têtes (`Idempotency-Key`).

### ⚪ L7. Vérifications effectuées
- Backend : `ServicesTest` réussi.
- Web : `tsc`, `eslint`, `prettier` sans erreur. Parcours vérifié dans le navigateur avec réponses simulées (`page.route`) : filtre conservé au retour, réponse (échec puis envoi), clôture sans message, fichier refusé puis joint, envoi en échec puis « Réessayer » avec la même clé, abandon de la saisie, confirmation et ouverture du ticket créé. Après clôture : retour à la liste filtrée, ticket « Clôturé ». Captures superposées aux PNG Figma : alignées (liste, détail, erreurs, formulaire, confirmation, panneaux).
- Mobile : `flutter analyze` sans remarque ; `test/tickets_test.dart` : 7 tests réussis (filtre conservé, réponse en échec puis envoyée, clôture puis retour à la liste, ticket clôturé, formulaire complet avec même clé au réessai, abandon, échecs, session expirée). Captures comparées aux maquettes : écart ≤ 1 px, hors hauteur des échanges de « sent » (§L5) et panneau des catégories (§L3).

## M. Centre d'aide et contact ACC-11, Web et mobile (2026-12-09)

Maquettes : Web `7796:10645` (home 10697, cat-account 54621:10525, cat-security 11006, cat-attachment 11154, cat-technical 11302, account 10901, security 10936, attachment 10971, technical 11006, results 10839, empty 10863, contact 10679, offline 10659, public 10778, publiccontact 54621:10915, public-account 11450, public-technical 11527, publicResults 11604, publicEmpty 11660) ; mobile `7796:5065` (mêmes états).

### 🟠 M1. Contenu statique repris des maquettes
- Aucune API d'aide n'existe. Les quatre thèmes et les quatre articles (résumé, encadré « Important », trois étapes) sont repris **mot pour mot** des maquettes, comme l'aide publique PUB-05 (§E11). Aucun article n'est ajouté.
- Les libellés propres au mobile sont conservés : « Rattachement » (Web : « Rattachement institutionnel »), « Récupérer mon compte » dans « QUESTIONS FRÉQUENTES », « Contact public » (Web : « Options de contact public »).
- Fichiers : `frontend-web/src/pages/help/content.ts`, `mobile/lib/features/help/data/help_content.dart`. **À valider** : rédaction et validation du contenu définitif par CAMPUS CONNECT (et, plus tard, une source administrable).

### 🟠 M2. Simulations de la maquette remplacées
- Panneaux « search » et « searchPublic » (« Choisissez un mot-clé de démonstration », « Simuler une indisponibilité ») : remplacés par une **vraie recherche**. Le champ filtre les articles visibles (titre, résumé, étapes, thème et sa description ; sans accents ni casse ; chaque mot doit figurer). « connexion » donne les deux articles de la maquette results ; « xyz123 » donne l'état empty avec ses deux suggestions.
- Web : `/aide/recherche?q=` (la saisie met l'adresse à jour) ; mobile : Entrée dans le champ de l'accueil ouvre la recherche, qui filtre pendant la saisie.
- Panneau « handoff » (transfert vers ACC-12 simulé) : obsolète, ACC-12 est réalisé. « Créer une demande » ouvre la nouvelle demande d'ACC-12 et « Consulter mes tickets » la liste.
- État « offline » (« Centre indisponible ») : le contenu est statique, il ne peut donc pas manquer. L'état est affiché quand le serveur ne répond pas à la vérification de session (`GET /auth/me`) ; « Réessayer » relance la vérification.

### 🟠 M3. Mode connecté ou public
- La session décide du mode : `GET /auth/me` réussi → connecté ; 401 (ou pas de jeton sur mobile) → public ; pas de réponse → « Centre indisponible ».
- Mode public (maquettes public*) : seuls les thèmes « Compte et connexion » et « Assistance technique » et leurs articles sont visibles. Un thème mène **directement à son article** (pas de page thème publique dans les maquettes). Une adresse réservée ouverte sans session ramène à l'accueil du centre d'aide.
- Contact public : « Canal d'assistance autorisé » avec le bouton inactif « Canal non configuré » (maquette). **À valider** : coordonnées publiques d'assistance, non fournies.
- « Se connecter » (Web) mémorise la page d'aide : après connexion, l'utilisateur y revient. La liste des retours autorisés (`services/auth/returnTo.ts`) inclut désormais les chemins de l'aide, des tickets (ACC-12) et des notifications (ACC-13), qui en étaient absents.

### 🟡 M4. Choix de présentation
- Page article Web : « DANS CET ARTICLE » liste les trois étapes ; un clic fait défiler jusqu'à l'étape et la marque comme active (Cobalt).
- Thème Web : la carte contact suit la liste d'articles (y 650 sur la maquette, un seul article).
- États sans maquette : chargement (indicateur discret), recherche vide (seul le titre et le champ restent affichés).
- Mobile : la recherche garde la requête d'ouverture dans l'adresse (`?q=`) ; les modifications suivantes ne la réécrivent pas (le champ garderait sinon un état neuf à chaque frappe).

### ⚪ M5. Liens raccordés à ACC-11
- Web : `authRoutes.help` et `authRoutes.joinHelp` → `/aide` (ACC-02 « Besoin d'aide ? », ACC-08 « Aide et assistance », ACC-15 « Aide »). Le pied de page public garde « Aide, FAQ » → `/faq` (PUB-05).
- Mobile : ACC-02, ACC-08 et ACC-15 ouvrent `/m/aide` dans l'application (plus le navigateur). La constante `WebPaths.help` (`/faq`) est retirée.
- Coquille Web partagée avec ACC-12 (`SupportShell`) : le lien d'en-tête (« Retour à mon compte » ou « Se connecter », 294 px) et le pied « CAMPUS CONNECT · Centre d'aide » sont des paramètres.

### ⚪ M6. Ressources ajoutées
- Icônes exportées copiées telles quelles : `recherche`, `fleche`, `livre`, `compte`, `securite`, `telephone`, `aucun-resultat`, `theme-compte`, `theme-securite`, `theme-rattachement`, `theme-technique`, `contact`, `indisponible` (`frontend-web/src/assets/help/` en 52 et 90 px, `mobile/assets/help/` en 56 et 120 px).
- Web : `pages/help/` (`HelpLayout`, `HelpPages`, `helpContext`, `content`, `help.module.css`). Mobile : `features/help/` (`help_screens.dart`, `data/help_content.dart`).

### ⚪ M7. Vérifications effectuées
- Backend (inchangé pour ACC-11) : `php artisan test`, 73 tests réussis (instance MySQL 3307 démarrée par `scripts/mysql-start.ps1`).
- Web : `tsc`, `eslint`, `prettier` sans erreur. Parcours vérifié dans le navigateur avec réponses simulées (`page.route`, aucune donnée en base) : recherche depuis l'accueil (« connexion » : 2 résultats ; « xyz123 » : aucun résultat et suggestions), thèmes, articles, contact, indisponible puis « Réessayer », mode public (2 thèmes, thème → article, contact public, adresse réservée → accueil), « Se connecter » avec retour mémorisé. Captures superposées aux PNG Figma (12 écrans) : alignées.
- Mobile : `flutter analyze` sans remarque ; `test/help_test.dart` : 6 tests réussis (recherche, parcours connecté jusqu'à « Consulter mes tickets », recherche et effacement, parcours public, article réservé sans session, indisponible puis « Réessayer »). Suite complète : 92 tests réussis. Captures comparées aux maquettes (10 écrans) : alignées, le « × » du champ de recherche est décalé d'environ 2 px.
