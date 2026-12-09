/// Modèles du compte (ACC-09 Profil et sécurité, KNOWN_ISSUES §H).
library;

/// Identité et coordonnées du compte (GET /me/profile).
class Profile {
  const Profile({
    required this.id,
    required this.email,
    this.emailVerified = false,
    this.firstName,
    this.lastName,
    this.phone,
    this.avatarUrl,
  });

  factory Profile.fromJson(Map<String, dynamic> json) {
    final avatar = json['avatar'];
    return Profile(
      id: (json['id'] as num).toInt(),
      email: json['email'] as String? ?? '',
      emailVerified: json['email_verified'] as bool? ?? false,
      firstName: json['first_name'] as String?,
      lastName: json['last_name'] as String?,
      phone: json['phone'] as String?,
      avatarUrl: avatar is Map<String, dynamic>
          ? avatar['url'] as String?
          : null,
    );
  }

  final int id;
  final String email;
  final bool emailVerified;
  final String? firstName;
  final String? lastName;
  final String? phone;

  /// URL signée temporaire de la photo, absente sans photo.
  final String? avatarUrl;

  String get fullName => [
    firstName,
    lastName,
  ].whereType<String>().where((s) => s.trim().isNotEmpty).join(' ');

  /// Initiales de l'avatar (« AD »), à défaut la première lettre de l'adresse.
  String get initials {
    final parts = [firstName, lastName]
        .whereType<String>()
        .map((s) => s.trim())
        .where((s) => s.isNotEmpty)
        .toList();
    if (parts.isNotEmpty) return parts.map((s) => s[0]).join().toUpperCase();
    return email.isEmpty ? '' : email[0].toUpperCase();
  }
}

/// Résultat de PATCH /me/profile.
class ProfileUpdate {
  const ProfileUpdate(this.profile, {this.verificationSent = false});
  final Profile profile;

  /// Nouvelle adresse : un lien de confirmation a été envoyé.
  final bool verificationSent;
}

enum MembershipKind { student, teacher, member }

/// Rattachement actif en lecture seule (GET /me/memberships).
class InstitutionMembership {
  const InstitutionMembership({
    required this.institutionId,
    required this.institutionName,
    required this.kind,
    this.reference,
    this.program,
    this.speciality,
    this.roles = const [],
  });

  factory InstitutionMembership.fromJson(Map<String, dynamic> json) {
    final institution = json['institution'] as Map<String, dynamic>? ?? {};
    return InstitutionMembership(
      institutionId: (institution['id'] as num?)?.toInt() ?? 0,
      institutionName: institution['name'] as String? ?? '',
      kind: switch (json['kind']) {
        'student' => MembershipKind.student,
        'teacher' => MembershipKind.teacher,
        _ => MembershipKind.member,
      },
      reference: json['reference'] as String?,
      program: json['program'] as String?,
      speciality: json['speciality'] as String?,
      roles: (json['roles'] as List? ?? const []).map((e) => '$e').toList(),
    );
  }

  final int institutionId;
  final String institutionName;
  final MembershipKind kind;

  /// Référence masquée « •••• 2026 ».
  final String? reference;

  /// « Licence 2 · Informatique » (étudiant inscrit).
  final String? program;

  /// Spécialité de l'enseignant.
  final String? speciality;
  final List<String> roles;
}

/// Préférence serveur : un type d'événement sur un canal (`push`, `email`).
class NotificationPreference {
  const NotificationPreference(this.kind, this.channel, this.enabled);

  factory NotificationPreference.fromJson(Map<String, dynamic> json) =>
      NotificationPreference(
        json['kind'] as String? ?? '',
        json['channel'] as String? ?? '',
        json['enabled'] as bool? ?? false,
      );

  final String kind;
  final String channel;
  final bool enabled;

  Map<String, dynamic> toJson() => {
    'kind': kind,
    'channel': channel,
    'enabled': enabled,
  };
}

/// Catégories facultatives de l'aperçu des préférences (maquette ACC-09 « preferences »).
/// Le serveur ne connaît que des types d'événement : regroupement à valider (KNOWN_ISSUES §H2).
enum AlertCategory {
  activities('Activités et échéances', 'Rappels autorisés', [
    'resource.published',
    'grades.published',
    'grades.corrected',
    'attendance.record_changed',
    'jury.published',
    'study_contract.approved',
    'enrollment.transition',
  ]),
  requests('Suivi des demandes', 'Mises à jour de vos dossiers', [
    'membership.decided',
    'service_request.updated',
    'support.reply',
    'support.assigned',
    'attendance.justification_decided',
    'document.revoked',
    'application.received',
  ]),
  announcements('Annonces institutionnelles', 'Communications', [
    'announcement.published',
    'event.published',
    'event.cancelled',
    'community.post',
    'message.received',
  ]);

  const AlertCategory(this.label, this.description, this.kinds);
  final String label;
  final String description;
  final List<String> kinds;
}

/// État de l'aperçu : catégories actives et canal e-mail.
class AlertPreview {
  const AlertPreview({required this.categories, required this.email});

  /// Lecture des préférences serveur. Valeurs par défaut du serveur : push actif, e-mail inactif.
  factory AlertPreview.fromPreferences(List<NotificationPreference> prefs) {
    bool value(String kind, String channel) {
      for (final p in prefs) {
        if (p.kind == kind && p.channel == channel) return p.enabled;
      }
      return channel == 'push';
    }

    final categories = {
      for (final c in AlertCategory.values)
        c: c.kinds.every((k) => value(k, 'push')),
    };
    final email = AlertCategory.values
        .where((c) => categories[c]!)
        .expand((c) => c.kinds)
        .any((k) => value(k, 'email'));
    return AlertPreview(categories: categories, email: email);
  }

  final Map<AlertCategory, bool> categories;
  final bool email;

  AlertPreview copyWith({Map<AlertCategory, bool>? categories, bool? email}) =>
      AlertPreview(
        categories: categories ?? this.categories,
        email: email ?? this.email,
      );

  /// Préférences à enregistrer (PUT /me/notification-preferences).
  List<NotificationPreference> toPreferences() => [
    for (final c in AlertCategory.values)
      for (final k in c.kinds) ...[
        NotificationPreference(k, 'push', categories[c]!),
        NotificationPreference(k, 'email', categories[c]! && email),
      ],
  ];
}

enum SessionKind { native, web }

/// Session ou appareil connecté (GET /auth/sessions). Aucun jeton n'est transmis.
class AccountSession {
  const AccountSession({
    required this.id,
    required this.kind,
    required this.label,
    this.lastActivity,
    this.current = false,
  });

  factory AccountSession.fromJson(Map<String, dynamic> json) => AccountSession(
    id: json['id'] as String? ?? '',
    kind: json['kind'] == 'web' ? SessionKind.web : SessionKind.native,
    label: json['label'] as String? ?? '',
    lastActivity: DateTime.tryParse(json['last_activity_at'] as String? ?? '')
        ?.toLocal(),
    current: json['current'] as bool? ?? false,
  );

  final String id;
  final SessionKind kind;

  /// Nom du jeton (appareil) ou agent utilisateur du navigateur.
  final String label;
  final DateTime? lastActivity;
  final bool current;

  /// « Samsung SM-S921B », « Chrome · Windows »…
  String get displayName {
    if (kind == SessionKind.web) return describeUserAgent(label);
    final name = label.trim();
    return name.isEmpty || name == 'application mobile'
        ? 'Appareil mobile'
        : name;
  }

  /// Ligne « Contexte » de la maquette.
  String get context =>
      kind == SessionKind.web ? 'Plateforme Web' : 'Application mobile';
}

/// Agent utilisateur → « Navigateur · Système » (ex. « Chrome · Windows »).
String describeUserAgent(String ua) {
  final browser = switch (ua) {
    _ when ua.contains('Edg/') => 'Edge',
    _ when ua.contains('OPR/') || ua.contains('Opera') => 'Opera',
    _ when ua.contains('Firefox/') => 'Firefox',
    _ when ua.contains('Chrome/') || ua.contains('CriOS/') => 'Chrome',
    _ when ua.contains('Safari/') => 'Safari',
    _ => null,
  };
  final system = switch (ua) {
    _ when ua.contains('Windows') => 'Windows',
    _ when ua.contains('Android') => 'Android',
    _ when ua.contains('iPhone') || ua.contains('iPad') => 'iOS',
    _ when ua.contains('Mac OS X') || ua.contains('Macintosh') => 'macOS',
    _ when ua.contains('CrOS') => 'ChromeOS',
    _ when ua.contains('Linux') => 'Linux',
    _ => null,
  };
  final parts = [browser, system].whereType<String>().toList();
  return parts.isEmpty ? 'Navigateur Web' : parts.join(' · ');
}
