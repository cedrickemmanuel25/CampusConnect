import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/nexus_tokens.g.dart';
import '../../auth/data/auth_repository.dart';
import '../../auth/data/evidence_picker.dart';
import '../../auth/presentation/auth_routes.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../data/account_models.dart';
import '../data/account_repository.dart';
import 'account_routes.dart';
import 'account_session.dart';
import 'widgets/account_ui.dart';

/// ACC-09 « profil » (maquette 134:6030) : avatar, identité, réglages, déconnexion.
class ProfileScreen extends ConsumerStatefulWidget {
  const ProfileScreen({super.key});

  @override
  ConsumerState<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends ConsumerState<ProfileScreen> {
  Profile? _profile;
  bool _failed = false;
  bool _uploading = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failed = false);
    try {
      final profile = await ref.read(accountRepositoryProvider).profile();
      if (mounted) setState(() => _profile = profile);
    } catch (e) {
      if (!mounted || sessionLost(context, ref, e)) return;
      setState(() => _failed = true);
    }
  }

  void _back() {
    if (context.canPop()) {
      context.pop();
    } else {
      context.go(AuthRoutes.spaces);
    }
  }

  void _askLogout() => showAccountSheet<void>(
    context,
    icon: AccountIcons.sheetLogout,
    title: 'Se déconnecter ?',
    text: 'Votre session sera fermée sur cet appareil.',
    actionLabel: 'Confirmer la déconnexion',
    actionKind: AccountButtonKind.danger,
    onAction: (sheet) async {
      Navigator.of(sheet).pop();
      await ref.read(authRepositoryProvider).logout();
      if (mounted) context.go(AuthRoutes.login);
    },
    linkLabel: 'Rester connecté',
  );

  void _askPhoto() => showAccountSheet<void>(
    context,
    icon: AccountIcons.sheetPhoto,
    title: 'Photo de profil',
    text: 'Choisissez une photo JPEG, PNG ou WebP.',
    actionLabel: 'Choisir une photo',
    onAction: (sheet) {
      Navigator.of(sheet).pop();
      _pickPhoto();
    },
    linkLabel: 'Annuler',
  );

  Future<void> _pickPhoto() async {
    final picked = await ref.read(avatarPickerProvider)();
    if (picked == null || !mounted) return;
    final ext = picked.name.split('.').last.toLowerCase();
    if (!avatarExtensions.contains(ext) || picked.size > evidenceMaxBytes) {
      _photoRejected();
      return;
    }
    setState(() => _uploading = true);
    try {
      final bytes = await picked.read();
      final profile = await ref
          .read(accountRepositoryProvider)
          .changeAvatar(picked.name, bytes);
      if (!mounted) return;
      setState(() {
        _profile = profile;
        _uploading = false;
      });
      showAccountSheet<void>(
        context,
        icon: AccountIcons.sheetDone,
        title: 'Photo sélectionnée',
        text: 'Votre photo de profil a été mise à jour.',
        actionLabel: 'Terminer',
        onAction: (sheet) => Navigator.of(sheet).pop(),
      );
    } catch (e) {
      if (!mounted) return;
      setState(() => _uploading = false);
      if (sessionLost(context, ref, e)) return;
      if (e is ApiException && e.kind == ApiErrorKind.network) {
        showSaveFailed(
          context,
          onRetry: _askPhoto,
          text: 'Vérifiez votre connexion, puis choisissez de nouveau votre photo.',
        );
      } else {
        _photoRejected();
      }
    }
  }

  void _photoRejected() => showSaveFailed(
    context,
    onRetry: _askPhoto,
    text: 'Choisissez une image JPEG, PNG ou WebP de 20 Mo au plus.',
  );

  @override
  Widget build(BuildContext context) {
    final profile = _profile;
    return AccountPage(
      title: 'Mon profil',
      onBack: _back,
      bottomGap: 76,
      actions: [
        AccountButton(
          label: 'Se déconnecter',
          kind: AccountButtonKind.danger,
          onTap: _askLogout,
        ),
      ],
      children: [
        if (profile == null && _failed)
          AccountLoadError(onRetry: _load)
        else if (profile == null)
          const Padding(
            padding: EdgeInsets.only(top: 64),
            child: Center(
              child: CircularProgressIndicator(color: NexusColors.brandCobalt),
            ),
          )
        else ...[
          const SizedBox(height: 13),
          Center(
            child: _Avatar(
              profile: profile,
              busy: _uploading,
              onEdit: _uploading ? null : _askPhoto,
            ),
          ),
          const SizedBox(height: 11),
          SizedBox(
            width: double.infinity,
            child: Text(
              profile.fullName.isEmpty ? profile.email : profile.fullName,
              textAlign: TextAlign.center,
              style: ccText(22, 27.7, weight: FontWeight.w700, display: true),
            ),
          ),
          const SizedBox(height: 4),
          SizedBox(
            width: double.infinity,
            child: Text(
              profile.email,
              textAlign: TextAlign.center,
              style: ccText(
                12,
                15.1,
                weight: FontWeight.w500,
                color: NexusColors.textSecondary,
              ),
            ),
          ),
          const SizedBox(height: 18),
          const SizedBox(
            height: 1,
            width: double.infinity,
            child: ColoredBox(color: NexusColors.borderSubtle),
          ),
          const SizedBox(height: 16),
          const AccountSectionLabel('PARAMÈTRES PERSONNELS'),
          const SizedBox(height: 11),
          SettingRow(
            icon: AccountIcons.user,
            label: 'Informations personnelles',
            description: 'Nom, contacts et photo',
            onTap: () => context.push(AccountRoutes.edit).then((_) => _load()),
          ),
          SettingRow(
            icon: AccountIcons.lock,
            label: 'Sécurité du compte',
            description: 'Mot de passe et sessions',
            onTap: () => context.push(AccountRoutes.security),
          ),
          SettingRow(
            icon: AccountIcons.bell,
            label: 'Préférences',
            description: 'Notifications et alertes',
            onTap: () => context.push(AccountRoutes.preferences),
          ),
          SettingRow(
            icon: AccountIcons.school,
            label: 'Rattachement institutionnel',
            description: 'Informations protégées',
            onTap: () => context.push(AccountRoutes.institution),
          ),
        ],
      ],
    );
  }
}

/// Avatar 102 px : photo ou initiales, anneau intérieur, bouton « Modifier la photo ».
class _Avatar extends StatelessWidget {
  const _Avatar({
    required this.profile,
    required this.onEdit,
    this.busy = false,
  });
  final Profile profile;
  final VoidCallback? onEdit;
  final bool busy;

  @override
  Widget build(BuildContext context) {
    final url = profile.avatarUrl;
    return SizedBox(
      width: 102,
      height: 102,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          Container(
            width: 102,
            height: 102,
            decoration: const BoxDecoration(
              color: NexusColors.surfaceBlueSoft,
              shape: BoxShape.circle,
            ),
            clipBehavior: Clip.antiAlias,
            child: url != null
                ? Image.network(
                    url,
                    fit: BoxFit.cover,
                    semanticLabel: 'Photo de profil',
                    errorBuilder: (_, _, _) => _Initials(profile.initials),
                  )
                : _Initials(profile.initials),
          ),
          if (busy)
            const Positioned.fill(
              child: Center(
                child: CircularProgressIndicator(
                  color: NexusColors.brandCobalt,
                ),
              ),
            ),
          Positioned(
            left: 72,
            top: 69,
            child: Semantics(
              button: true,
              label: 'Modifier la photo',
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: onEdit,
                // Zone tactile de 44 px autour du bouton de 32 px.
                child: SizedBox(
                  width: 44,
                  height: 44,
                  child: Center(
                    child: SvgPicture.asset(
                      AccountIcons.photoButton,
                      width: 32,
                      height: 32,
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Initials extends StatelessWidget {
  const _Initials(this.text);
  final String text;

  @override
  Widget build(BuildContext context) => Center(
    child: Container(
      width: 88,
      height: 88,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        border: Border.all(color: NexusColors.borderAvatarRing),
      ),
      child: OverflowBox(
        maxWidth: 102,
        child: Text(
          text,
          textAlign: TextAlign.center,
          style: ccText(
            30.6,
            38.6,
            weight: FontWeight.w700,
            color: NexusColors.brandCobalt,
            display: true,
          ),
        ),
      ),
    ),
  );
}
