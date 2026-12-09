/// Modèles de l'authentification native (docs/setup/API.md, « Authentification et compte »).
library;

class Account {
  const Account({
    required this.id,
    required this.email,
    this.firstName,
    this.lastName,
    this.emailVerified = false,
  });

  factory Account.fromJson(Map<String, dynamic> json) => Account(
    id: (json['id'] as num).toInt(),
    email: json['email'] as String? ?? '',
    firstName: json['first_name'] as String?,
    lastName: json['last_name'] as String?,
    emailVerified: json['email_verified'] as bool? ?? false,
  );

  final int id;
  final String email;
  final String? firstName;
  final String? lastName;

  /// Adresse confirmée (ACC-07 : identité réutilisée sans nouvelle confirmation).
  final bool emailVerified;

  /// « Prénom Nom » renseigné sur le compte, vide sinon.
  String get fullName => [
    firstName,
    lastName,
  ].whereType<String>().where((s) => s.trim().isNotEmpty).join(' ');

  /// Nom affiché dans l'en-tête ACC-06 (à défaut, l'adresse e-mail).
  String get displayName => fullName.isEmpty ? email : fullName;
}

/// Espace autorisé (habilitation active) renvoyé par le serveur — jamais un rôle choisi librement.
class AuthContext {
  const AuthContext({
    required this.id,
    required this.scope,
    required this.label,
    required this.roleCode,
    required this.roleLabel,
  });

  factory AuthContext.fromJson(Map<String, dynamic> json) {
    final role = json['role'] as Map<String, dynamic>? ?? const {};
    return AuthContext(
      id: json['context_id'] as String,
      scope: json['scope'] as String? ?? 'local',
      label: json['label'] as String? ?? '',
      roleCode: role['code'] as String? ?? '',
      roleLabel: role['label'] as String? ?? '',
    );
  }

  final String id;

  /// `local`, `central` ou `company`.
  final String scope;

  /// « Établissement — Rôle » (construit par le serveur).
  final String label;
  final String roleCode;
  final String roleLabel;

  String get organization {
    final head = label.split(' — ').first;
    return head.isEmpty ? label : head;
  }
}

class ContextList {
  const ContextList({required this.contexts, required this.webOnlyCount});

  factory ContextList.fromJson(Map<String, dynamic> json) => ContextList(
    contexts: (json['contexts'] as List? ?? const [])
        .cast<Map<String, dynamic>>()
        .map(AuthContext.fromJson)
        .toList(),
    webOnlyCount: (json['web_only_count'] as num?)?.toInt() ?? 0,
  );

  final List<AuthContext> contexts;

  /// Habilitations actives réservées au Web (état « Votre espace est sur le Web »).
  final int webOnlyCount;
}

/// Statut d'une demande de rattachement (table `institution_users`).
enum MembershipStatus { pending, active, refused, suspended }

/// Demande telle que la renvoie GET /auth/membership-requests (route secondaire,
/// docs/setup/KNOWN_ISSUES.md §G2).
class MembershipRequest {
  const MembershipRequest({
    required this.id,
    required this.reference,
    required this.status,
    required this.institutionName,
    this.requestedAt,
    this.decidedAt,
    this.reason,
    this.updatedAt,
  });

  factory MembershipRequest.fromJson(Map<String, dynamic> json) {
    final institution =
        json['institution'] as Map<String, dynamic>? ?? const {};
    DateTime? date(String key) => switch (json[key]) {
      final String s => DateTime.tryParse(s)?.toLocal(),
      _ => null,
    };
    return MembershipRequest(
      id: (json['request_id'] as num).toInt(),
      reference: json['reference'] as String? ?? '',
      status: MembershipStatus.values.firstWhere(
        (s) => s.name == json['status'],
        orElse: () => MembershipStatus.pending,
      ),
      institutionName: institution['name'] as String? ?? '',
      requestedAt: date('requested_at'),
      decidedAt: date('decided_at'),
      reason: json['reason'] as String?,
      updatedAt: date('updated_at'),
    );
  }

  final int id;

  /// Référence affichée (« RAT-2026-0042 »), construite par le serveur.
  final String reference;
  final MembershipStatus status;
  final String institutionName;
  final DateTime? requestedAt;
  final DateTime? decidedAt;

  /// Motif communiqué à l'étudiant, seulement en cas de refus.
  final String? reason;
  final DateTime? updatedAt;
}

/// Établissement publié, recherché par son nom (GET /public/institutions?q=).
class InstitutionOption {
  const InstitutionOption({
    required this.id,
    required this.name,
    this.evidenceRequired = false,
  });

  factory InstitutionOption.fromJson(Map<String, dynamic> json) =>
      InstitutionOption(
        id: (json['institution_id'] as num).toInt(),
        name: json['name'] as String? ?? '',
        evidenceRequired: json['evidence_required'] as bool? ?? false,
      );

  final int id;
  final String name;

  /// Justificatif exigé. Champ attendu, pas encore fourni par l'API (KNOWN_ISSUES §G3) :
  /// absent = aucune pièce demandée, parcours « sans pièce » de la maquette.
  final bool evidenceRequired;
}

/// Pièce déposée dans l'espace du compte (POST /me/files).
class UploadedFile {
  const UploadedFile({required this.id, required this.name});

  factory UploadedFile.fromJson(Map<String, dynamic> json) => UploadedFile(
    id: (json['file_id'] as num).toInt(),
    name: json['original_name'] as String? ?? '',
  );

  final int id;
  final String name;
}
