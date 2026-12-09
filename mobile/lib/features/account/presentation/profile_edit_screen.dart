import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/account_models.dart';
import '../data/account_repository.dart';
import 'account_routes.dart';
import 'account_session.dart';
import 'widgets/account_ui.dart';

/// Indicatif affiché devant le numéro (maquette « Champ téléphone »).
const phonePrefix = '+225';

final _emailPattern = RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$');
final _phonePattern = RegExp(r'^\+?[0-9 ().-]{6,32}$');

/// ACC-09 « modifier » (maquette 134:6067) : seuls l'adresse e-mail et le téléphone sont
/// modifiables ; le nom est géré par le service habilité (KNOWN_ISSUES §H1).
class ProfileEditScreen extends ConsumerStatefulWidget {
  const ProfileEditScreen({super.key});

  @override
  ConsumerState<ProfileEditScreen> createState() => _ProfileEditScreenState();
}

class _ProfileEditScreenState extends ConsumerState<ProfileEditScreen> {
  final _email = TextEditingController();
  final _phone = TextEditingController();
  Profile? _profile;
  String? _speciality;
  bool _failed = false;
  bool _saving = false;
  String? _emailError;
  String? _phoneError;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _email.dispose();
    _phone.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    final repo = ref.read(accountRepositoryProvider);
    try {
      final profile = await repo.profile();
      // Bloc professionnel conditionnel : spécialité de l'enseignant, en lecture seule.
      final memberships = await repo.memberships().catchError(
        (_) => const <InstitutionMembership>[],
      );
      if (!mounted) return;
      setState(() {
        _profile = profile;
        _email.text = profile.email;
        _phone.text = _national(profile.phone);
        _speciality = memberships
            .where((m) => m.kind == MembershipKind.teacher)
            .map((m) => m.speciality)
            .whereType<String>()
            .where((s) => s.isNotEmpty)
            .firstOrNull;
      });
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _failed = true);
    }
  }

  /// « +225 07 00 00 00 00 » → « 07 00 00 00 00 » (un autre indicatif reste visible).
  static String _national(String? phone) {
    final value = (phone ?? '').trim();
    return value.startsWith(phonePrefix)
        ? value.substring(phonePrefix.length).trim()
        : value;
  }

  String? get _phoneValue {
    final value = _phone.text.trim();
    if (value.isEmpty) return null;
    return value.startsWith('+') ? value : '$phonePrefix $value';
  }

  bool get _dirty {
    final profile = _profile;
    if (profile == null) return false;
    return _email.text.trim() != profile.email ||
        _phone.text.trim() != _national(profile.phone);
  }

  void _leave() => context.go(AccountRoutes.profile);

  void _back() {
    if (_dirty) {
      confirmAbandon(context, _leave);
    } else {
      _leave();
    }
  }

  Future<void> _save() async {
    final email = _email.text.trim();
    final phone = _phoneValue;
    setState(() {
      _emailError = _emailPattern.hasMatch(email)
          ? null
          : 'Veuillez saisir une adresse e-mail valide.';
      _phoneError = phone == null || _phonePattern.hasMatch(phone)
          ? null
          : 'Veuillez saisir un numéro de téléphone valide.';
    });
    if (_emailError != null || _phoneError != null) return;
    setState(() => _saving = true);
    try {
      final result = await ref
          .read(accountRepositoryProvider)
          .updateProfile(email: email, phone: phone);
      if (!mounted) return;
      setState(() {
        _saving = false;
        _profile = result.profile;
      });
      showAccountSheet<void>(
        context,
        icon: AccountIcons.sheetDone,
        title: 'Modifications enregistrées',
        text: result.verificationSent
            ? 'Confirmez votre nouvelle adresse avec le lien reçu par e-mail.'
            : 'Vos coordonnées ont été mises à jour.',
        actionLabel: 'Retour au profil',
        onAction: (sheet) {
          Navigator.of(sheet).pop();
          _leave();
        },
      );
    } catch (e) {
      if (!mounted) return;
      setState(() => _saving = false);
      if (sessionLost(context, ref, e)) return;
      if (e is ApiException && e.kind == ApiErrorKind.validation) {
        setState(() {
          _emailError = e.fields['email']?.first;
          _phoneError = e.fields['phone']?.first;
          if (_emailError == null && _phoneError == null) {
            _emailError = 'Veuillez saisir une adresse e-mail valide.';
          }
        });
        return;
      }
      showSaveFailed(context, onRetry: _save);
    }
  }

  @override
  Widget build(BuildContext context) {
    final profile = _profile;
    return PopScope(
      canPop: !_dirty,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _back();
      },
      child: AccountPage(
        title: 'Informations personnelles',
        titleSize: 25,
        titleLineHeight: 31.5,
        subtitle: 'Gérez vos coordonnées et votre identité.',
        subtitleGap: 14,
        onBack: _back,
        actions: [
          AccountButton(
            label: 'Enregistrer les modifications',
            busy: _saving,
            onTap: profile != null ? _save : null,
          ),
          const SizedBox(height: 3),
          AccountLink(label: 'Annuler', onTap: _back),
        ],
        children: [
          if (profile == null && _failed)
            AccountLoadError(onRetry: _load)
          else if (profile == null)
            const Padding(
              padding: EdgeInsets.only(top: 64),
              child: Center(
                child: CircularProgressIndicator(
                  color: NexusColors.brandCobalt,
                ),
              ),
            )
          else ...[
            const SizedBox(height: 36),
            LockedField(
              label: 'Nom complet',
              value: profile.fullName.isEmpty ? '—' : profile.fullName,
            ),
            const SizedBox(height: 13),
            _Reserved(
              child: AccountInput(
                label: 'Adresse e-mail',
                controller: _email,
                error: _emailError,
                keyboardType: TextInputType.emailAddress,
                autofillHints: const [AutofillHints.email],
                textInputAction: TextInputAction.next,
                onChanged: (_) => setState(() => _emailError = null),
              ),
            ),
            const SizedBox(height: 6),
            _Reserved(
              child: AccountInput(
                label: 'Téléphone',
                controller: _phone,
                error: _phoneError,
                prefix: phonePrefix,
                keyboardType: TextInputType.phone,
                autofillHints: const [AutofillHints.telephoneNumberNational],
                textInputAction: TextInputAction.done,
                onChanged: (_) => setState(() => _phoneError = null),
              ),
            ),
            const SizedBox(height: 6),
            const AccountNote(
              title: 'Informations protégées',
              text: 'Certaines données sont gérées uniquement par le service institutionnel habilité.',
            ),
            if (_speciality != null) ...[
              const SizedBox(height: 9),
              _ReadOnlyBox(label: 'Spécialité', value: _speciality!),
            ],
          ],
        ],
      ),
    );
  }
}

/// Réserve la hauteur du composant (88 px) pour que le message d'erreur ne décale rien.
class _Reserved extends StatelessWidget {
  const _Reserved({required this.child});
  final Widget child;

  @override
  Widget build(BuildContext context) => ConstrainedBox(
    constraints: const BoxConstraints(minHeight: 88),
    child: Align(alignment: Alignment.topLeft, child: child),
  );
}

/// « Bloc professionnel conditionnel » (enseignant) : spécialité, donnée de l'établissement.
class _ReadOnlyBox extends StatelessWidget {
  const _ReadOnlyBox({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Semantics(
    label: label,
    value: value,
    readOnly: true,
    excludeSemantics: true,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        AccountFieldLabel(label),
        const SizedBox(height: 4),
        Container(
          height: 43,
          width: double.infinity,
          padding: const EdgeInsets.symmetric(horizontal: 13),
          alignment: Alignment.centerLeft,
          decoration: BoxDecoration(
            color: NexusColors.surfaceWhite,
            border: Border.all(color: NexusColors.borderSubtle),
            borderRadius: BorderRadius.circular(10),
          ),
          child: Text(value, style: ccText(13, 16.4, weight: FontWeight.w500)),
        ),
      ],
    ),
  );
}
