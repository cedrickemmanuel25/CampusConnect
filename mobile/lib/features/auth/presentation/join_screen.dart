import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../data/auth_models.dart';
import '../data/auth_repository.dart';
import '../data/evidence_picker.dart';
import 'auth_routes.dart';
import 'widgets/auth_ui.dart';
import 'widgets/join_ui.dart';

enum _View {
  loading,
  loadError,
  identity,
  emailWait,
  emailFailed,
  emailResent,
  emailConfirmed,
  institution,
  proof,
  review,
  duplicate,
  submitted,
  invitationInfo,
}

enum _SendError { none, send, offline }

const _offlineMessage =
    'Connexion indisponible. Vos informations restent affichées.';
const _matriculeRequired = 'Le matricule est obligatoire.';

/// ACC-07 Demande de rattachement étudiant — mobile (Figma 86:2824, états 86:2875).
///
/// Parcours en 4 étapes : identité (réutilisée si un compte est connecté ; sinon, option C du porteur
/// du 2026-12-08, KNOWN_ISSUES §G1 : nom et adresse saisis, compte créé et lien d'activation envoyé),
/// établissement et matricule, justificatif seulement s'il est exigé, récapitulatif puis transmission
/// → ACC-08. Le lien d'activation (ACC-05), le lien d'invitation nominative et le lien de confirmation
/// d'adresse s'ouvrent sur la plateforme Web (pas de liens d'application) : après l'activation,
/// « J'ai confirmé mon adresse » mène à la connexion, puis le parcours reprend ici.
class JoinScreen extends ConsumerStatefulWidget {
  const JoinScreen({super.key});

  @override
  ConsumerState<JoinScreen> createState() => _JoinScreenState();
}

class _JoinScreenState extends ConsumerState<JoinScreen> {
  _View _view = _View.loading;
  Account? _account;
  bool _busy = false;
  String? _identityMessage;

  /// Personne non connectée : identité saisie (option C).
  bool _guest = false;
  final _nameInput = TextEditingController();
  final _emailInput = TextEditingController();
  final _nameFocus = FocusNode();
  final _emailFocus = FocusNode();
  bool _nameTouched = false;
  bool _emailTouched = false;
  bool _serverEmailInvalid = false;

  final _query = TextEditingController();
  final _queryFocus = FocusNode();
  final _matricule = TextEditingController();
  final _matriculeFocus = FocusNode();
  Timer? _debounce;
  int _searchSeq = 0;
  List<InstitutionOption>? _results;
  String? _searchMessage;
  InstitutionOption? _institution;
  String? _institutionMessage;
  String? _matriculeMessage;

  UploadedFile? _evidence;
  bool _proofRejected = false;

  _SendError _sendError = _SendError.none;
  int? _requestId;

  AuthRepository get _auth => ref.read(authRepositoryProvider);

  @override
  void initState() {
    super.initState();
    // Champ quitté vide après le choix de l'établissement : état « institution-required ».
    _matriculeFocus.addListener(() {
      if (!_matriculeFocus.hasFocus &&
          _institution != null &&
          _view == _View.institution &&
          _matricule.text.trim().isEmpty &&
          mounted) {
        setState(() => _matriculeMessage = _matriculeRequired);
      }
    });
    // Champs d'identité quittés : les messages d'erreur peuvent s'afficher.
    _nameFocus.addListener(() {
      if (!_nameFocus.hasFocus && mounted) setState(() => _nameTouched = true);
    });
    _emailFocus.addListener(() {
      if (!_emailFocus.hasFocus && mounted) {
        setState(() => _emailTouched = true);
      }
    });
    _start();
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _query.dispose();
    _queryFocus.dispose();
    _nameInput.dispose();
    _nameFocus.dispose();
    _emailFocus.dispose();
    _emailInput.dispose();
    _matricule.dispose();
    _matriculeFocus.dispose();
    super.dispose();
  }

  void _toLogin() {
    ref.read(returnToProvider).set(AuthRoutes.join);
    context.go(AuthRoutes.login);
  }

  Future<void> _start() async {
    setState(() => _view = _View.loading);
    if (!await _auth.hasToken()) {
      if (mounted) _startAsGuest();
      return;
    }
    try {
      final account = await _auth.me();
      final requests = await _auth.myRequests().catchError(
        (Object _) => const <MembershipRequest>[],
      );
      if (!mounted) return;
      final pending = requests
          .where((r) => r.status == MembershipStatus.pending)
          .firstOrNull;
      if (pending != null) {
        context.go(AuthRoutes.joinTracking(pending.id));
        return;
      }
      setState(() {
        _account = account;
        _view = _View.identity;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.kind == ApiErrorKind.unauthenticated) {
        await _auth.clearLocalSession();
        if (mounted) _startAsGuest();
        return;
      }
      setState(() => _view = _View.loadError);
    }
  }

  void _startAsGuest() => setState(() {
    _guest = true;
    _account = null;
    _view = _View.identity;
  });

  void _go(_View next) => setState(() {
    _sendError = _SendError.none;
    _view = next;
  });

  /// « Quitter » : retour au choix d'espace du compte connecté (ACC-06), ou à la connexion.
  void _quit() => context.go(_guest ? AuthRoutes.login : AuthRoutes.spaces);

  Future<void> _backToLogin() async {
    await _auth.logout();
    if (mounted) context.go(AuthRoutes.login);
  }

  // ── Identité et adresse ───────────────────────────────────────────────────────────────────

  // Identité saisie sans compte. Maquette identity-error (86:2928) : l'adresse est signalée dès la
  // saisie (après « @ » ou en quittant le champ) ; le bouton reste inactif tant que la saisie est
  // incomplète (opacité 0,5 des états vide et erreur).
  bool get _guestReady =>
      splitFullName(_nameInput.text) != null && isValidEmail(_emailInput.text);

  bool get _emailInvalid {
    final value = _emailInput.text.trim();
    return _serverEmailInvalid ||
        (value.isNotEmpty &&
            !isValidEmail(value) &&
            (_emailTouched || value.contains('@')));
  }

  String? get _nameMessage =>
      _nameTouched &&
          _nameInput.text.trim().isNotEmpty &&
          splitFullName(_nameInput.text) == null
      ? 'Renseignez votre nom et votre prénom.'
      : null;

  Future<void> _sendLink() async {
    final identity = _guest ? splitFullName(_nameInput.text) : null;
    if (identity != null) {
      await _auth.register(
        firstName: identity.firstName,
        lastName: identity.lastName,
        email: _emailInput.text.trim(),
      );
    } else {
      await _auth.sendVerificationEmail();
    }
  }

  Future<void> _confirmAddress() async {
    if (_busy) return;
    if (_guest && !_guestReady) return;
    setState(() {
      _busy = true;
      _identityMessage = null;
    });
    try {
      await _sendLink();
      if (mounted) _go(_View.emailWait);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          if (e.fields.containsKey('email')) {
            _serverEmailInvalid = true;
          } else {
            _identityMessage = e.kind == ApiErrorKind.network
                ? _offlineMessage
                : e.message;
          }
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _checkAddress() async {
    if (_busy) return;
    // Sans compte connecté : l'activation s'est faite sur le Web, la connexion ouvre la session ici.
    if (_guest) return _toLogin();
    setState(() => _busy = true);
    try {
      final account = await _auth.me();
      if (!mounted) return;
      _account = account;
      _go(account.emailVerified ? _View.emailConfirmed : _View.emailFailed);
    } on ApiException {
      if (mounted) _go(_View.emailFailed);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _resend() async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await _sendLink();
      if (mounted) _go(_View.emailResent);
    } on ApiException {
      if (mounted) _go(_View.emailFailed);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  // ── Établissement et matricule ────────────────────────────────────────────────────────────

  /// Recherche d'établissement : au moins 2 caractères, 300 ms après la frappe.
  void _onQuery(String value) {
    _debounce?.cancel();
    final seq = ++_searchSeq;
    setState(() {
      _institution = null;
      _institutionMessage = null;
      if (value.trim().length < 2) {
        _results = null;
        _searchMessage = null;
      }
    });
    final term = value.trim();
    if (term.length < 2) return;
    _debounce = Timer(const Duration(milliseconds: 300), () async {
      try {
        final items = await _auth.searchInstitutions(term);
        if (!mounted || seq != _searchSeq) return;
        setState(() {
          _results = items;
          _searchMessage = null;
        });
      } on ApiException catch (e) {
        if (!mounted || seq != _searchSeq) return;
        setState(() {
          _results = null;
          _searchMessage = e.kind == ApiErrorKind.network
              ? _offlineMessage
              : e.message;
        });
      }
    });
  }

  void _choose(InstitutionOption option) {
    _debounce?.cancel();
    _searchSeq++;
    _query.text = option.name;
    FocusScope.of(context).unfocus();
    setState(() {
      _institution = option;
      _results = null;
      _institutionMessage = null;
      if (!option.evidenceRequired) _evidence = null;
    });
  }

  void _resetSearch() {
    _debounce?.cancel();
    _searchSeq++;
    _query.clear();
    setState(() {
      _results = null;
      _searchMessage = null;
      _institution = null;
    });
    _queryFocus.requestFocus();
  }

  void _continueFromInstitution() {
    final institution = _institution;
    if (institution == null) return;
    if (_matricule.text.trim().isEmpty) {
      setState(() => _matriculeMessage = _matriculeRequired);
      return;
    }
    FocusScope.of(context).unfocus();
    _go(institution.evidenceRequired ? _View.proof : _View.review);
  }

  // ── Justificatif ──────────────────────────────────────────────────────────────────────────

  Future<void> _pickEvidence() async {
    if (_busy) return;
    final picked = await ref.read(evidencePickerProvider)();
    if (picked == null || !mounted) return;
    final extension = picked.name.split('.').last.toLowerCase();
    if (picked.size > evidenceMaxBytes ||
        !evidenceExtensions.contains(extension)) {
      setState(() {
        _evidence = null;
        _proofRejected = true;
      });
      return;
    }
    setState(() {
      _busy = true;
      _proofRejected = false;
    });
    try {
      final uploaded = await _auth.uploadEvidence(
        picked.name,
        await picked.read(),
      );
      if (mounted) setState(() => _evidence = uploaded);
    } catch (_) {
      if (mounted) {
        setState(() {
          _evidence = null;
          _proofRejected = true;
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  // ── Transmission ──────────────────────────────────────────────────────────────────────────

  Future<void> _submit() async {
    final institution = _institution;
    final account = _account;
    if (_busy || institution == null || account == null) return;
    setState(() {
      _busy = true;
      _sendError = _SendError.none;
    });
    try {
      final id = await _auth.submitMembership(
        institutionId: institution.id,
        email: account.email,
        matricule: _matricule.text.trim(),
        evidenceFileId: _evidence?.id,
      );
      if (!mounted) return;
      setState(() {
        _requestId = id;
        _view = _View.submitted;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        switch (e.code) {
          case 'REQUEST_PENDING' ||
              'MATRICULE_ALREADY_LINKED' ||
              'ALREADY_MEMBER' ||
              'MEMBERSHIP_SUSPENDED':
            _view = _View.duplicate;
          case 'EMAIL_NOT_VERIFIED':
            _account = Account(
              id: account.id,
              email: account.email,
              firstName: account.firstName,
              lastName: account.lastName,
            );
            _view = _View.identity;
          case 'STUDENT_NOT_FOUND':
            _matriculeMessage = e.message;
            _view = _View.institution;
          case 'INSTITUTION_UNAVAILABLE':
            _institutionMessage = e.message;
            _view = _View.institution;
          case 'FILE_NOT_FOUND':
            _evidence = null;
            _proofRejected = true;
            _view = _View.proof;
          default:
            _sendError = e.kind == ApiErrorKind.network
                ? _SendError.offline
                : _SendError.send;
        }
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  // ── Écrans ────────────────────────────────────────────────────────────────────────────────

  Widget _button(String label, VoidCallback? onPressed, {bool busy = false}) =>
      AuthPrimaryButton(label: label, onPressed: onPressed, busy: busy);

  Widget _link(String label, VoidCallback? onTap) =>
      AuthTextAction(label: label, onTap: onTap);

  Widget _back(String label, _View to) => _link(label, () => _go(to));

  JoinScaffold _shell({
    required int step,
    required String title,
    required List<Widget> children,
    Widget? primary,
    Widget? secondary,
  }) => JoinScaffold(
    step: step,
    title: title,
    onQuit: _quit,
    primary: primary,
    secondary: secondary,
    children: children,
  );

  @override
  Widget build(BuildContext context) => switch (_view) {
    _View.loading => _shell(
      step: 1,
      title: 'Votre identité',
      children: const [
        SizedBox(height: 60),
        ProgressTrack(label: 'Chargement de votre dossier'),
      ],
    ),
    _View.loadError => _shell(
      step: 1,
      title: 'Votre identité',
      primary: _button('Réessayer', _start),
      children: const [
        JoinStatus(
          asset: JoinVisuals.interrupted,
          large: true,
          heading: 'Connexion indisponible',
          text: 'Vérifiez votre connexion Internet, puis réessayez.',
        ),
      ],
    ),
    _View.identity => _identity(),
    _View.emailWait || _View.emailFailed || _View.emailResent => _email(),
    _View.emailConfirmed => _shell(
      step: 1,
      title: 'Vérifiez votre e-mail',
      primary: _button('Continuer', () => _go(_View.institution)),
      children: const [
        JoinStatus(
          asset: JoinVisuals.seal,
          heading: 'Adresse e-mail confirmée',
          text: 'Vous pouvez maintenant identifier votre établissement.',
        ),
      ],
    ),
    _View.institution => _institutionView(),
    _View.proof => _proof(),
    _View.review => _review(),
    _View.duplicate => _shell(
      step: 4,
      title: 'Votre demande',
      primary: _button('Retour à la connexion', _backToLogin),
      children: const [
        JoinStatus(
          asset: JoinVisuals.interrupted,
          large: true,
          heading: 'La scolarité doit examiner votre demande',
          text: 'La situation nécessite un contrôle par la scolarité. Aucune donnée d’un autre dossier ne peut être affichée.',
        ),
      ],
    ),
    _View.submitted => _shell(
      step: 4,
      title: 'Votre demande',
      primary: _button('Suivre ma demande', () {
        final id = _requestId;
        if (id != null) context.go(AuthRoutes.joinTracking(id));
      }),
      children: const [
        JoinStatus(
          asset: JoinVisuals.submitted,
          large: true,
          height: 144,
          heading: 'Votre dossier est transmis',
          text: 'Votre demande doit être examinée par la scolarité. Vos droits étudiants ne sont pas encore actifs.',
        ),
      ],
    ),
    _View.invitationInfo => _shell(
      step: 1,
      title: 'Votre invitation',
      primary: _button('Revenir au formulaire', () => _go(_View.identity)),
      children: const [
        JoinStatus(
          asset: JoinVisuals.envelope,
          heading: 'Ouvrez votre lien nominatif reçu.',
          text: 'Le lien est lié à votre identité et à votre établissement.',
        ),
      ],
    ),
  };

  Widget _identity() {
    final account = _account;
    final verified = account?.emailVerified ?? false;
    final message = _identityMessage;
    return _shell(
      step: 1,
      title: 'Votre identité',
      primary: verified
          ? _button('Continuer', () => _go(_View.institution))
          : _button(
              _busy ? 'Envoi en cours…' : 'Confirmer mon adresse',
              _busy || (_guest && !_guestReady) ? null : _confirmAddress,
              busy: _busy,
            ),
      secondary: _back('J’ai reçu une invitation', _View.invitationInfo),
      children: [
        JoinIntro(
          verified
              ? 'Votre identité déjà confirmée est réutilisée.'
              : 'Commencez par vos coordonnées personnelles.',
        ),
        const SizedBox(height: 29),
        if (_guest) ...[
          JoinField(
            label: 'Nom et prénom *',
            controller: _nameInput,
            hint: 'Votre nom et prénom',
            focusNode: _nameFocus,
            invalid: _nameMessage != null,
            textInputAction: TextInputAction.next,
            onChanged: (_) => setState(() => _nameTouched = false),
          ),
          if (_nameMessage != null) ...[
            const SizedBox(height: 4),
            JoinMessage(_nameMessage!),
          ],
          const SizedBox(height: 24),
          JoinField(
            label: 'Adresse e-mail *',
            controller: _emailInput,
            hint: 'Votre adresse e-mail',
            keyboardType: TextInputType.emailAddress,
            focusNode: _emailFocus,
            invalid: _emailInvalid || message != null,
            textInputAction: TextInputAction.done,
            onChanged: (_) => setState(() {
              _emailTouched = false;
              _serverEmailInvalid = false;
              _identityMessage = null;
            }),
            onSubmitted: (_) => _confirmAddress(),
          ),
          if (_emailInvalid || message != null) ...[
            const SizedBox(height: 4),
            JoinMessage(
              _emailInvalid
                  ? 'Renseignez une adresse e-mail valide.'
                  : message!,
            ),
          ],
        ] else ...[
          JoinField(label: 'Nom et prénom *', value: account?.fullName ?? ''),
          const SizedBox(height: 24),
          JoinField(
            label: 'Adresse e-mail *',
            value: account?.email ?? '',
            invalid: message != null,
          ),
          if (message != null) ...[
            const SizedBox(height: 4),
            JoinMessage(message),
          ],
        ],
      ],
    );
  }

  Widget _email() {
    final (heading, text) = switch (_view) {
      _View.emailFailed => (
        'Consultez votre boîte de réception.',
        'L’adresse n’est pas encore confirmée. Ouvrez le lien reçu et réessayez.',
      ),
      _View.emailResent => (
        'Nouveau lien demandé',
        'Consultez votre boîte de réception. Ouvrez le nouveau lien, puis revenez ici pour confirmer votre adresse.',
      ),
      _ => (
        'Consultez votre boîte de réception.',
        'Un lien de confirmation est demandé pour ${_account?.email ?? _emailInput.text.trim()}. Ouvrez-le, puis revenez ici.',
      ),
    };
    return _shell(
      step: 1,
      title: 'Vérifiez votre e-mail',
      primary: _button(
        _busy ? 'Vérification…' : 'J’ai confirmé mon adresse',
        _busy ? null : _checkAddress,
        busy: _busy,
      ),
      // Maquette « email-resent » : plus de lien de renvoi après une nouvelle demande.
      secondary: _view == _View.emailResent
          ? null
          : _link('Renvoyer le lien', _busy ? null : _resend),
      children: [
        JoinStatus(asset: JoinVisuals.envelope, heading: heading, text: text),
      ],
    );
  }

  Widget _institutionView() {
    final results = _results;
    final searching =
        _institution == null && (results != null || _searchMessage != null);
    final empty = results != null && results.isEmpty;
    final searchMessage =
        _institutionMessage ??
        _searchMessage ??
        (empty
            ? 'Aucun établissement trouvé. Modifiez votre recherche.'
            : null);
    final matriculeMessage = _matriculeMessage;
    final canContinue =
        _institution != null && _matricule.text.trim().isNotEmpty;
    return _shell(
      step: 2,
      title: 'Votre établissement',
      // Pendant la recherche, la maquette retire le bouton sans déplacer le lien.
      primary: searching
          ? null
          : _button('Continuer', canContinue ? _continueFromInstitution : null),
      secondary: _back('Retour à l’identité', _View.identity),
      children: [
        const JoinIntro('Sélectionnez votre établissement actif.'),
        const SizedBox(height: 27),
        JoinField(
          label: 'Établissement *',
          hint: 'Rechercher un établissement',
          controller: _query,
          focusNode: _queryFocus,
          invalid: _institutionMessage != null,
          onChanged: _onQuery,
          textInputAction: TextInputAction.search,
        ),
        if (searching) ...[
          ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 141),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (searchMessage != null) ...[
                  const SizedBox(height: 20),
                  JoinMessage(
                    searchMessage,
                    tone: _institutionMessage != null || _searchMessage != null
                        ? JoinMessageTone.danger
                        : JoinMessageTone.warning,
                  ),
                ],
                if (results != null && results.isNotEmpty) ...[
                  const SizedBox(height: 14),
                  Semantics(
                    label: 'Établissements trouvés',
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        for (final (i, option) in results.indexed) ...[
                          if (i > 0) const SizedBox(height: 9),
                          JoinChoice(
                            name: option.name,
                            status: 'Établissement actif',
                            onTap: () => _choose(option),
                          ),
                        ],
                      ],
                    ),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 19),
          _link('Modifier la recherche', _resetSearch),
        ] else ...[
          if (_institutionMessage != null) ...[
            const SizedBox(height: 4),
            JoinMessage(_institutionMessage!),
          ],
          const SizedBox(height: 22),
          JoinField(
            label: 'Matricule local *',
            hint: 'Votre matricule',
            controller: _matricule,
            focusNode: _matriculeFocus,
            enabled: _institution != null,
            invalid: matriculeMessage != null,
            onChanged: (_) => setState(() => _matriculeMessage = null),
            onSubmitted: (_) => _continueFromInstitution(),
            textInputAction: TextInputAction.done,
          ),
          if (matriculeMessage != null) ...[
            const SizedBox(height: 4),
            JoinMessage(matriculeMessage),
          ],
        ],
      ],
    );
  }

  Widget _proof() {
    final evidence = _evidence;
    return _shell(
      step: 3,
      title: 'Votre justificatif',
      primary: _button(
        'Continuer',
        evidence != null && !_busy ? () => _go(_View.review) : null,
      ),
      secondary: _back('Retour à l’établissement', _View.institution),
      children: [
        const JoinIntro(
          'La scolarité demande un justificatif pour contrôler votre rattachement.',
        ),
        const SizedBox(height: 34),
        JoinDropzone(
          title: _busy
              ? 'Dépôt en cours…'
              : evidence?.name ?? 'Ajouter un justificatif',
          text: evidence != null
              ? 'Pièce sélectionnée'
              : 'Choisir une pièce autorisée',
          busy: _busy,
          onTap: _pickEvidence,
        ),
        if (evidence != null) ...[
          const SizedBox(height: 16),
          _link('Retirer ou remplacer la pièce', _pickEvidence),
        ],
        if (_proofRejected) ...[
          const SizedBox(height: 23),
          const JoinMessage(
            'Pièce non acceptée. Choisissez un fichier autorisé.',
          ),
        ],
      ],
    );
  }

  Widget _review() {
    final account = _account;
    final evidence = _evidence;
    final editable = !_busy;
    final error = _sendError;
    return _shell(
      step: 4,
      title: 'Récapitulatif',
      primary: _button(
        _busy
            ? 'Transmission en cours…'
            : error != _SendError.none
            ? 'Réessayer'
            : 'Soumettre ma demande',
        _busy ? null : _submit,
        busy: _busy,
      ),
      secondary: _busy
          ? null
          : _back(
              'Retour à l’étape précédente',
              evidence != null ? _View.proof : _View.institution,
            ),
      children: [
        const JoinIntro('Vérifiez vos informations avant transmission.'),
        const SizedBox(height: 24),
        JoinSummaryRow(
          label: 'Identité',
          value: [
            account?.fullName ?? '',
            account?.email ?? '',
          ].where((s) => s.isNotEmpty).join(' · '),
          onEdit: editable ? () => _go(_View.identity) : null,
        ),
        const SizedBox(height: 10),
        JoinSummaryRow(
          label: 'Établissement et matricule',
          value: '${_institution?.name ?? ''} · ${_matricule.text.trim()}',
          onEdit: editable ? () => _go(_View.institution) : null,
        ),
        if (evidence != null) ...[
          const SizedBox(height: 10),
          JoinSummaryRow(
            label: 'Justificatif',
            value: evidence.name,
            onEdit: editable ? () => _go(_View.proof) : null,
          ),
        ],
        const SizedBox(height: 20),
        switch (error) {
          _SendError.offline => const JoinMessage(_offlineMessage),
          _SendError.send => const JoinMessage(
            'Envoi impossible. Réessayez sans ressaisir le dossier.',
          ),
          _SendError.none => const JoinMessage(
            'Aucun accès scolaire avant l’approbation.',
            tone: JoinMessageTone.neutral,
          ),
        },
      ],
    );
  }
}
