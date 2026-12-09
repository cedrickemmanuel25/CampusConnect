<?php

/*
|--------------------------------------------------------------------------
| CAMPUS CONNECT — catalogue des rôles, permissions et canaux
|--------------------------------------------------------------------------
| Sources : cahier des charges §7.4 (matrice des habilitations), §7.5 (répartition Mobile / Web),
| §7.7 (habilitations granulaires) et colonne « accès » du catalogue API §11.8.
|
| - « scope » d'un rôle : local (rattachement à une institution), central (CAMPUS CONNECT) ou
|   company (recruteur d'une entreprise vérifiée) — RG-17.
| - « mobile » : le rôle peut ouvrir un contexte avec un jeton natif (application Flutter). Les
|   autres rôles sont « Web uniquement » (§7.5) : refusés au jeton natif (RG-18).
| - Une permission « web » est refusée au jeton natif même si le rôle la possède (RG-18).
|
| Ce catalogue est versionné ici puis synchronisé en base (tables roles, permissions,
| role_permissions) par RoleCatalogSeeder. Répartition précise Mobile/Web : décision D10 ouverte.
*/

return [

    'timezone_default' => 'Africa/Abidjan',

    // Adresse du front Web (liens des courriels : réinitialisation, invitations).
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    'roles' => [
        // --- Espaces locaux (application mobile + Web) ---
        'student' => ['label' => 'Étudiant', 'scope' => 'local', 'mobile' => true],
        'teacher' => ['label' => 'Enseignant', 'scope' => 'local', 'mobile' => true],
        'pedagogy_manager' => ['label' => 'Responsable pédagogique', 'scope' => 'local', 'mobile' => true],
        'institution_admin' => ['label' => "Administrateur d'établissement", 'scope' => 'local', 'mobile' => true],
        'registrar' => ['label' => 'Scolarité', 'scope' => 'local', 'mobile' => true],
        // --- Profils spécialisés locaux (Web uniquement) ---
        'librarian' => ['label' => 'Bibliothécaire', 'scope' => 'local', 'mobile' => false],
        'campus_life' => ['label' => 'Responsable vie universitaire / communication', 'scope' => 'local', 'mobile' => false],
        'moderator' => ['label' => 'Modérateur', 'scope' => 'local', 'mobile' => false],
        // --- Administration centrale (Web uniquement) ---
        'central_admin' => ['label' => 'Administrateur central', 'scope' => 'central', 'mobile' => false],
        'central_approver' => ['label' => 'Approbateur central', 'scope' => 'central', 'mobile' => false],
        'central_commercial' => ['label' => 'Commercial central', 'scope' => 'central', 'mobile' => false],
        'central_ops' => ['label' => 'Exploitation centrale', 'scope' => 'central', 'mobile' => false],
        'central_compliance' => ['label' => 'Conformité centrale', 'scope' => 'central', 'mobile' => false],
        'central_security' => ['label' => 'Sécurité centrale', 'scope' => 'central', 'mobile' => false],
        'central_communication' => ['label' => 'Communication centrale', 'scope' => 'central', 'mobile' => false],
        'support_agent' => ['label' => 'Agent support', 'scope' => 'central', 'mobile' => false],
        'career_officer' => ['label' => 'Responsable stages / insertion', 'scope' => 'central', 'mobile' => false],
        // --- Entreprise (Web uniquement) ---
        'recruiter' => ['label' => 'Recruteur', 'scope' => 'company', 'mobile' => false],
    ],

    /*
    | code => [description, canal]. Canal « any » = mobile et Web ; « web » = session Web uniquement.
    */
    'permissions' => [
        // AUTH / INST
        'membership.decide' => ['Décider des demandes de rattachement', 'web'],
        'roles.assign' => ['Attribuer et révoquer les rôles locaux', 'web'],
        'institution.manage' => ['Créer et gérer les établissements (central)', 'web'],
        'institution.decide' => ['Décider de l\'ouverture ou du statut d\'un établissement', 'web'],
        'institution.settings.manage' => ['Configurer les paramètres de l\'établissement', 'web'],
        // ORG / ETU / ENS
        'structure.manage' => ['Gérer la structure académique (facultés, filières, années, groupes, salles)', 'web'],
        'structure.read' => ['Consulter la structure académique', 'any'],
        'curriculum.manage' => ['Gérer les versions de programme', 'web'],
        'assignment.manage' => ['Gérer les affectations d\'enseignement', 'web'],
        'student.manage' => ['Gérer les dossiers étudiants et inscriptions', 'web'],
        'student.read' => ['Consulter les dossiers étudiants', 'any'],
        'teacher.manage' => ['Inviter et désactiver les enseignants', 'web'],
        'teaching.self' => ['Consulter ses groupes, effectifs et profil enseignant', 'any'],
        // TAB / EDT
        'dashboard.self' => ['Consulter et personnaliser son tableau de bord', 'any'],
        'schedule.manage' => ['Planifier les séances', 'web'],
        'schedule.publish' => ['Publier, déplacer ou annuler les séances', 'web'],
        'schedule.self.read' => ['Consulter son emploi du temps', 'any'],
        // NOT
        'grades.enter' => ['Saisir les notes en brouillon', 'any'],
        'grades.submit' => ['Soumettre un lot de notes', 'web'],
        'grades.validate' => ['Valider ou renvoyer un lot de notes', 'web'],
        'grades.publish' => ['Publier un lot validé', 'web'],
        'grades.correction.request' => ['Demander la correction d\'une note publiée', 'web'],
        'grades.correction.decide' => ['Décider d\'une correction de note', 'web'],
        'results.read' => ['Consulter les notes nominatives de son périmètre', 'any'],
        // RES / BIB / EXA
        'resources.manage' => ['Publier supports et devoirs', 'any'],
        'resources.read' => ['Consulter cours, supports et fichiers autorisés', 'any'],
        'submissions.read' => ['Consulter les remises de devoirs', 'any'],
        'library.catalog.manage' => ['Gérer le catalogue de la bibliothèque', 'web'],
        'library.file.access' => ['Accéder aux fichiers de la bibliothèque', 'any'],
        'assessments.manage' => ['Créer et publier évaluations et quiz', 'web'],
        // COM / MSG / ANN
        'community.groups.manage' => ['Créer et gérer les groupes communautaires', 'web'],
        'community.participate' => ['Participer aux groupes, publier, commenter', 'any'],
        'moderation.report' => ['Signaler un contenu', 'any'],
        'moderation.review' => ['Examiner les signalements attribués', 'web'],
        'moderation.decide' => ['Décider d\'une mesure de modération', 'web'],
        'messaging.use' => ['Utiliser la messagerie', 'any'],
        'announcements.publish' => ['Publier des annonces dans son périmètre', 'any'],
        'events.manage' => ['Organiser des événements', 'web'],
        // DEM / NTF / STA / SUP
        'service_requests.create' => ['Déposer une demande administrative', 'any'],
        'service_requests.process' => ['Traiter les demandes administratives', 'web'],
        'reports.local' => ['Produire les rapports de l\'établissement', 'web'],
        'central.metrics.read' => ['Consulter les indicateurs agrégés', 'web'],
        'support.ticket.read' => ['Lire les tickets assignés', 'web'],
        'support.ticket.respond' => ['Répondre aux tickets assignés', 'web'],
        'support.escalate' => ['Escalader un ticket', 'web'],
        // PUB
        'public.profiles.manage' => ['Publier les fiches publiques des établissements', 'web'],
        'contact.manage' => ['Traiter les demandes de contact / démonstration', 'web'],
        // PRO
        'career.company.review' => ['Vérifier les entreprises', 'web'],
        'career.offers.publish' => ['Publier des offres (insertion)', 'web'],
        'career.guides.manage' => ['Gérer les conseils professionnels', 'web'],
        'company.profile.manage' => ['Gérer le profil de son entreprise', 'web'],
        'company.offers.manage' => ['Gérer les offres de son entreprise', 'web'],
        'company.applications.read' => ['Lire les candidatures reçues', 'web'],
        // §7.7 — habilitations granulaires
        'admission.manage' => ['Enregistrer et décider les admissions', 'web'],
        'enrollment.manage' => ['Gérer inscriptions pédagogiques et contrats', 'web'],
        'enrollment.transition' => ['Enregistrer transferts, interruptions, reprises', 'web'],
        'student.self.read' => ['Lire son propre parcours, décisions et documents', 'any'],
        'student.complete' => ['Clôturer une formation', 'web'],
        'campus.manage' => ['Gérer les campus', 'web'],
        'campus.assign' => ['Affecter formations, groupes et salles aux campus', 'web'],
        'attendance.record' => ['Saisir la feuille d\'appel', 'any'],
        'attendance.approve' => ['Valider les corrections d\'assiduité', 'web'],
        'attendance.self.justify' => ['Déposer un justificatif d\'absence', 'any'],
        'attendance.justification.review' => ['Décider des justificatifs', 'web'],
        'attendance.report' => ['Consulter les rapports d\'assiduité', 'web'],
        'lmd.rule.manage' => ['Préparer et simuler les règlements de calcul', 'web'],
        'lmd.rule.approve' => ['Approuver un règlement de calcul', 'web'],
        'jury.prepare' => ['Préparer une session de jury', 'web'],
        'jury.decide' => ['Délibérer et approuver en tant que membre de jury', 'web'],
        'jury.publish' => ['Publier les décisions de jury', 'web'],
        'jury.rectify' => ['Ouvrir une rectification de jury', 'web'],
        'document.template.manage' => ['Gérer les modèles de documents', 'web'],
        'document.template.approve' => ['Approuver un modèle de document', 'web'],
        'document.issue' => ['Émettre un document officiel', 'web'],
        'document.revoke' => ['Révoquer un document officiel', 'web'],
        'central.contract.manage' => ['Gérer offres commerciales et contrats', 'web'],
        'central.entitlement.manage' => ['Gérer modules et limites des établissements', 'web'],
        'central.ops.manage' => ['Superviser l\'exploitation et les incidents', 'web'],
        'central.content.publish' => ['Publier le contenu éditorial public', 'web'],
        'central.integration.retry' => ['Relancer les imports en échec', 'web'],
        'central.privacy.review' => ['Traiter les demandes relatives aux données', 'web'],
        'central.roles.delegate' => ['Attribuer les rôles centraux', 'web'],
        'central.roles.approve' => ['Approuver une délégation de rôle central', 'web'],
    ],

    /*
    | Rôle => permissions. « Un rôle d'administration locale n'accorde pas automatiquement tous ces
    | droits » (§7.7) ; les approbations distinctes (validateur ≠ auteur) sont contrôlées en plus.
    */
    'role_permissions' => [
        'student' => [
            'structure.read', 'dashboard.self', 'schedule.self.read', 'resources.read', 'library.file.access',
            'community.participate', 'moderation.report', 'messaging.use', 'service_requests.create',
            'student.self.read', 'attendance.self.justify',
        ],
        'teacher' => [
            'structure.read', 'teaching.self', 'dashboard.self', 'schedule.self.read', 'grades.enter',
            'grades.submit', 'grades.correction.request', 'results.read', 'resources.manage', 'resources.read',
            'submissions.read', 'library.file.access', 'assessments.manage', 'community.participate',
            'moderation.report', 'messaging.use', 'announcements.publish', 'attendance.record',
        ],
        'pedagogy_manager' => [
            'structure.read', 'structure.manage', 'curriculum.manage', 'assignment.manage', 'student.read', 'dashboard.self',
            'schedule.manage', 'schedule.publish', 'schedule.self.read', 'grades.validate', 'grades.publish',
            'grades.correction.decide', 'results.read', 'resources.read', 'assessments.manage',
            'announcements.publish', 'messaging.use', 'enrollment.manage', 'campus.assign', 'attendance.approve',
            'attendance.justification.review', 'attendance.report', 'lmd.rule.manage', 'lmd.rule.approve',
            'jury.prepare', 'jury.decide', 'jury.publish', 'jury.rectify', 'reports.local',
        ],
        'registrar' => [
            'membership.decide', 'structure.read', 'structure.manage', 'student.manage', 'student.read', 'dashboard.self',
            'admission.manage', 'enrollment.manage', 'enrollment.transition', 'student.complete',
            'attendance.justification.review', 'attendance.report', 'document.template.manage',
            'document.issue', 'document.revoke', 'service_requests.process', 'messaging.use',
        ],
        'institution_admin' => [
            'roles.assign', 'institution.settings.manage', 'structure.manage', 'structure.read', 'student.read',
            'teacher.manage', 'dashboard.self', 'announcements.publish', 'campus.manage', 'campus.assign',
            'document.template.approve', 'reports.local', 'messaging.use',
        ],
        'librarian' => ['library.catalog.manage', 'library.file.access', 'structure.read'],
        'campus_life' => ['community.groups.manage', 'community.participate', 'events.manage', 'announcements.publish', 'structure.read'],
        'moderator' => ['moderation.review', 'moderation.decide'],
        'central_admin' => ['institution.manage', 'central.metrics.read', 'central.entitlement.manage'],
        'central_approver' => ['institution.decide', 'central.roles.approve'],
        'central_commercial' => ['central.contract.manage'],
        'central_ops' => ['central.ops.manage', 'central.integration.retry', 'central.metrics.read'],
        'central_compliance' => ['central.privacy.review'],
        'central_security' => ['central.roles.delegate'],
        'central_communication' => ['central.content.publish', 'public.profiles.manage', 'contact.manage', 'announcements.publish'],
        'support_agent' => ['support.ticket.read', 'support.ticket.respond', 'support.escalate'],
        'career_officer' => ['career.company.review', 'career.offers.publish', 'career.guides.manage'],
        'recruiter' => ['company.profile.manage', 'company.offers.manage', 'company.applications.read'],
    ],

    /*
    | Rôles locaux qu'un rôle peut déléguer (F-AUTH-04). « Toute délégation est limitée aux droits du
    | délégant » (RG-01) : pas d'auto-élévation, pas de rôle central ni d'administration locale
    | délégué localement (le référent est habilité par le central, F-INST-02). Proposition à
    | confirmer avec la décision D02 (rôles spécialisés).
    */
    'delegation' => [
        'institution_admin' => ['teacher', 'pedagogy_manager', 'registrar', 'librarian', 'campus_life', 'moderator'],
    ],

    /*
    | Fichiers privés (§11.2 stockage, RG-08) : disque privé, type réel contrôlé (finfo), taille
    | bornée, analyse avant diffusion. Analyseur « basic » = contrôle de type/extension seulement :
    | aucun antivirus n'est installé en développement (voir docs/setup/KNOWN_ISSUES.md).
    */
    'files' => [
        'disk' => env('CAMPUS_FILES_DISK', 'local'),
        'max_kb' => (int) env('CAMPUS_FILES_MAX_KB', 20480),
        'scanner' => env('CAMPUS_FILES_SCANNER', 'basic'),
        'url_ttl_minutes' => 10,
        'mimes' => [
            'application/pdf' => ['pdf'],
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/webp' => ['webp'],
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['pptx'],
            'text/plain' => ['txt', 'csv'],
            'text/csv' => ['csv'],
        ],
    ],

    // D03 (ouverte) : doubles inscriptions simultanées selon règlement — refusées par défaut.
    'enrollment' => ['allow_multiple_per_year' => false],

    /*
     * F-STA-01 : masquage des petits groupes dans les rapports agrégés (« selon seuil décidé »).
     * null = aucun masquage tant que le seuil n'est pas arrêté (décision ouverte, KNOWN_ISSUES).
     */
    'reports' => ['small_group_threshold' => env('CAMPUS_REPORT_SMALL_GROUP_THRESHOLD')],

    'pagination' => ['default' => 25, 'max' => 100],

    'idempotency_ttl_hours' => 24,
];
