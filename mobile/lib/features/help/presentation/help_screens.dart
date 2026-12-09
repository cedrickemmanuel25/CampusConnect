import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/nexus_tokens.g.dart';
import '../../account/presentation/account_routes.dart';
import '../../auth/presentation/auth_routes.dart';
import '../../auth/presentation/widgets/auth_ui.dart';
import '../../support/presentation/support_ui.dart';
import '../data/help_content.dart';

/// ACC-11 Centre d'aide et contact, mobile (maquettes « Mobile/Commun/ACC-11/V2/* », 7796:5065).
/// Ordonnées citées : cadre Figma 390 × 844 (barre système 42, retour à y 50, contenu dès y 94).
/// La session décide du mode : connecté (quatre thèmes) ou public (thèmes publics seulement) ;
/// sans réponse du serveur, l'état « Centre indisponible » (7796:5088) s'affiche.

TextStyle _secondary(double size, double height) => ccText(
  size,
  height,
  weight: FontWeight.w500,
  color: NexusColors.textSecondary,
);

TextStyle _label() =>
    ccText(11, 13.9, weight: FontWeight.w700, color: NexusColors.textSecondary);

void _backToHelp(BuildContext context) {
  if (context.canPop()) {
    context.pop();
  } else {
    context.go(HelpRoutes.home);
  }
}

/// Attend le mode (connecté, public, indisponible) avant d'afficher l'écran.
class _ModeGate extends ConsumerWidget {
  const _ModeGate({required this.builder});
  final Widget Function(BuildContext context, bool isPublic) builder;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final mode = ref.watch(helpModeProvider);
    return switch (mode) {
      AsyncData(value: HelpMode.offline) => _Unavailable(
        onRetry: () => ref.invalidate(helpModeProvider),
      ),
      AsyncData(:final value) => builder(context, value == HelpMode.public),
      AsyncError() => _Unavailable(
        onRetry: () => ref.invalidate(helpModeProvider),
      ),
      _ => SupportScaffold(
        onBack: () => _backToHelp(context),
        backLabel: 'Retour',
        children: const [
          SizedBox(
            height: 200,
            child: Center(
              child: CircularProgressIndicator(
                color: NexusColors.brandCobalt,
                strokeWidth: 2.4,
              ),
            ),
          ),
        ],
      ),
    };
  }
}

/// Titre Sora, signature Solar 30 × 3 et chapô.
class _Heading extends StatelessWidget {
  const _Heading({
    required this.title,
    required this.size,
    required this.lineHeight,
    required this.markGap,
    required this.lead,
    required this.leadGap,
    this.leadSize = 13,
    this.leadHeight = 16.4,
  });
  final String title;
  final double size;
  final double lineHeight;
  final double markGap;
  final String lead;
  final double leadGap;
  final double leadSize;
  final double leadHeight;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Semantics(
        header: true,
        child: Text(
          title,
          style: ccText(
            size,
            lineHeight,
            weight: FontWeight.w700,
            display: true,
          ),
        ),
      ),
      SizedBox(height: markGap),
      const _Mark(),
      SizedBox(height: leadGap),
      Text(lead, style: _secondary(leadSize, leadHeight)),
    ],
  );
}

class _Mark extends StatelessWidget {
  const _Mark();
  @override
  Widget build(BuildContext context) => Container(
    width: 30,
    height: 3,
    decoration: BoxDecoration(
      color: NexusColors.brandSolar,
      borderRadius: BorderRadius.circular(2),
    ),
  );
}

const _rule = ColoredBox(
  color: NexusColors.borderSubtle,
  child: SizedBox(height: 1, width: double.infinity),
);

/// Champ « Rechercher dans l'aide » 342 × 54, rayon 11 : loupe 22 à (15, 16), texte à 49.
/// Accueil : Porcelain, Entrée ouvre la recherche. Page Recherche : blanc, filet Cobalt, « × ».
class _SearchField extends StatelessWidget {
  const _SearchField({
    required this.controller,
    this.onSubmitted,
    this.onChanged,
    this.onClear,
    this.active = false,
    this.autofocus = false,
  });
  final TextEditingController controller;
  final ValueChanged<String>? onSubmitted;
  final ValueChanged<String>? onChanged;
  final VoidCallback? onClear;
  final bool active;
  final bool autofocus;

  @override
  Widget build(BuildContext context) => Container(
    height: 54,
    decoration: BoxDecoration(
      color: active ? NexusColors.surfaceWhite : NexusColors.surfacePorcelain,
      borderRadius: BorderRadius.circular(11),
      border: Border.all(
        color: active ? NexusColors.brandCobalt : NexusColors.borderSubtle,
      ),
    ),
    child: Row(
      children: [
        const SizedBox(width: 14),
        SvgPicture.asset(HelpAssets.search, width: 22, height: 22),
        const SizedBox(width: 12),
        Expanded(
          child: TextField(
            controller: controller,
            autofocus: autofocus,
            textInputAction: TextInputAction.search,
            onSubmitted: onSubmitted,
            onChanged: onChanged,
            cursorColor: NexusColors.brandCobalt,
            style: ccText(14, 17.6, weight: FontWeight.w500),
            decoration: InputDecoration(
              isCollapsed: true,
              border: InputBorder.none,
              hintText: 'Rechercher dans l’aide',
              hintStyle: _secondary(14, 17.6),
              semanticCounterText: '',
            ),
          ),
        ),
        if (onClear != null && controller.text.isNotEmpty)
          Semantics(
            button: true,
            label: 'Effacer la recherche',
            excludeSemantics: true,
            child: InkWell(
              onTap: onClear,
              borderRadius: BorderRadius.circular(6),
              child: SizedBox(
                width: 44,
                height: 44,
                child: Center(child: Text('×', style: _secondary(22, 27.7))),
              ),
            ),
          )
        else
          const SizedBox(width: 16),
      ],
    ),
  );
}

/// Ligne catégorie 342 × 69 : tuile 43 (0, 10), titre (56, 12), description (56, 33), flèche (322, 24).
class _ThemeRow extends StatelessWidget {
  const _ThemeRow({required this.theme, required this.onTap});
  final HelpTheme theme;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: '${theme.title}, ${theme.description}',
    excludeSemantics: true,
    child: InkWell(
      onTap: onTap,
      child: SizedBox(
        height: 69,
        child: Stack(
          children: [
            Positioned(
              left: 0,
              top: 10,
              child: Container(
                width: 43,
                height: 43,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: NexusColors.surfaceBlueSoft,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: SvgPicture.asset(theme.icon, width: 23, height: 23),
              ),
            ),
            Positioned(
              left: 56,
              right: 30,
              top: 12,
              child: Text(
                theme.title,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: ccText(14, 17.6, weight: FontWeight.w700),
              ),
            ),
            Positioned(
              left: 56,
              right: 30,
              top: 33,
              child: Text(theme.description, style: _secondary(11.5, 14.5)),
            ),
            Positioned(
              left: 322,
              top: 24,
              child: SvgPicture.asset(HelpAssets.arrow, width: 18, height: 18),
            ),
            const Positioned(left: 56, right: 0, bottom: 0, child: _rule),
          ],
        ),
      ),
    ),
  );
}

/// Ligne article : livre 20 (0, 15), titre 13.5/17 (31, 10), flèche 18 (322, 20) ; filet en bas
/// sur les lignes de 76 px.
class _ArticleRow extends StatelessWidget {
  const _ArticleRow({
    required this.title,
    required this.onTap,
    this.height = 76,
  });
  final String title;
  final VoidCallback onTap;
  final double height;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: title,
    excludeSemantics: true,
    child: InkWell(
      onTap: onTap,
      child: SizedBox(
        height: height,
        child: Stack(
          children: [
            Positioned(
              left: 0,
              top: 15,
              child: SvgPicture.asset(HelpAssets.book, width: 20, height: 20),
            ),
            Positioned(
              left: 31,
              right: 30,
              top: 10,
              child: Text(
                title,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: ccText(13.5, 17, weight: FontWeight.w700),
              ),
            ),
            Positioned(
              left: 322,
              top: 20,
              child: SvgPicture.asset(HelpAssets.arrow, width: 18, height: 18),
            ),
            if (height >= 76)
              const Positioned(left: 0, right: 0, bottom: 0, child: _rule),
          ],
        ),
      ),
    ),
  );
}

/// « Vous avez encore besoin d'aide ? » : Porcelain, rayon 12, bouton 310 × 43.
class _ContactCard extends StatelessWidget {
  const _ContactCard({required this.isPublic, this.height = 126});
  final bool isPublic;
  final double height;

  @override
  Widget build(BuildContext context) => Container(
    height: height,
    padding: const EdgeInsets.fromLTRB(15, 13, 15, 0),
    decoration: BoxDecoration(
      color: NexusColors.surfacePorcelain,
      borderRadius: BorderRadius.circular(12),
      border: Border.all(color: NexusColors.borderSubtle),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Vous avez encore besoin d’aide ?',
          style: ccText(15, 18.9, weight: FontWeight.w700),
        ),
        const SizedBox(height: 7.1),
        Text(
          isPublic
              ? 'Consultez les options publiques autorisées.'
              : 'Contactez le service d’assistance habilité.',
          style: _secondary(12, 15.1),
        ),
        const Spacer(),
        SupportButton(
          label: isPublic ? 'Options de contact' : 'Contacter l’assistance',
          height: 43,
          onTap: () => context.push(HelpRoutes.contact),
        ),
        const SizedBox(height: 13),
      ],
    ),
  );
}

/// Maquettes home (7796:5142) et public (7796:5218).
class HelpScreen extends StatefulWidget {
  const HelpScreen({super.key});

  @override
  State<HelpScreen> createState() => _HelpScreenState();
}

class _HelpScreenState extends State<HelpScreen> {
  final _query = TextEditingController();

  @override
  void dispose() {
    _query.dispose();
    super.dispose();
  }

  void _search(String value) {
    if (value.trim().isEmpty) return;
    context.push(HelpRoutes.search(value.trim()));
    _query.clear();
  }

  @override
  Widget build(BuildContext context) => _ModeGate(
    builder: (context, isPublic) {
      final themes = HelpTheme.visible(isPublic: isPublic);
      void openTheme(HelpTheme t) => context.push(
        isPublic
            ? HelpRoutes.article(HelpArticle.ofTheme(t))
            : HelpRoutes.theme(t),
      );
      return SupportScaffold(
        onBack: () =>
            context.go(isPublic ? AuthRoutes.login : AccountRoutes.profile),
        backLabel: isPublic ? 'Se connecter' : 'Retour à mon compte',
        children: [
          const SizedBox(height: 12),
          _Heading(
            title: 'Centre d’aide',
            size: 28,
            lineHeight: 35.3,
            markGap: 11.7,
            lead: isPublic
                ? 'Consultez l’aide sans vous connecter.'
                : 'Trouvez rapidement une réponse.',
            leadGap: 15,
            leadSize: 12.5,
            leadHeight: 15.8,
          ),
          const SizedBox(height: 13.2),
          _SearchField(controller: _query, onSubmitted: _search),
          const SizedBox(height: 24),
          Text('PARCOURIR PAR CATÉGORIE', style: _label()),
          const SizedBox(height: 8.1),
          for (final t in themes)
            _ThemeRow(theme: t, onTap: () => openTheme(t)),
          SizedBox(height: isPublic ? 21 : 24),
          Text('QUESTIONS FRÉQUENTES', style: _label()),
          const SizedBox(height: 6.1),
          for (final a in HelpArticle.frequent)
            _ArticleRow(
              title: a.shortTitle,
              height: 45,
              onTap: () => context.push(HelpRoutes.article(a)),
            ),
          if (isPublic) ...[
            const SizedBox(height: 20),
            const _ContactCard(isPublic: true, height: 124),
            const SizedBox(height: 21),
            SupportButton(
              label: 'Se connecter',
              kind: SupportButtonKind.outline,
              onTap: () => context.go(AuthRoutes.login),
            ),
          ] else ...[
            const SizedBox(height: 30),
            _rule,
            const SizedBox(height: 2),
            SupportButton(
              label: 'Contacter l’assistance',
              onTap: () => context.push(HelpRoutes.contact),
            ),
          ],
        ],
      );
    },
  );
}

/// Maquettes cat-account (7807:5248), cat-security, cat-attachment, cat-technical. Sans connexion,
/// la maquette public mène directement à l'article du thème.
class HelpThemeScreen extends StatelessWidget {
  const HelpThemeScreen({super.key, required this.slug});
  final String? slug;

  @override
  Widget build(BuildContext context) {
    final theme = HelpTheme.bySlug(slug);
    if (theme == null) return const HelpScreen();
    return _ModeGate(
      builder: (context, isPublic) {
        if (isPublic) {
          return _ArticleView(
            article: HelpArticle.ofTheme(theme),
            isPublic: true,
          );
        }
        final article = HelpArticle.ofTheme(theme);
        return SupportScaffold(
          onBack: () => _backToHelp(context),
          backLabel: 'Retour',
          footerBottom: 76,
          footer: const _ContactCard(isPublic: false),
          children: [
            const SizedBox(height: 17),
            SvgPicture.asset(theme.tile, width: 56, height: 56),
            const SizedBox(height: 20),
            _Heading(
              title: theme.title,
              size: 27,
              lineHeight: 34,
              markGap: 7,
              lead: 'Retrouvez les guides liés à ce thème.',
              leadGap: 18,
            ),
            const SizedBox(height: 38.6),
            Text('ARTICLES D’AIDE', style: _label()),
            const SizedBox(height: 9.1),
            _ArticleRow(
              title: article.title,
              onTap: () => context.push(HelpRoutes.article(article)),
            ),
          ],
        );
      },
    );
  }
}

/// Maquettes account (7796:5360), security, attachment, technical, public-account, public-technical.
class HelpArticleScreen extends StatelessWidget {
  const HelpArticleScreen({super.key, required this.slug});
  final String? slug;

  @override
  Widget build(BuildContext context) {
    final article = HelpArticle.bySlug(slug);
    if (article == null) return const HelpScreen();
    return _ModeGate(
      builder: (context, isPublic) => isPublic && !article.theme.isPublic
          ? const HelpScreen()
          : _ArticleView(article: article, isPublic: isPublic),
    );
  }
}

class _ArticleView extends StatelessWidget {
  const _ArticleView({required this.article, required this.isPublic});
  final HelpArticle article;
  final bool isPublic;

  @override
  Widget build(BuildContext context) => SupportScaffold(
    onBack: () => _backToHelp(context),
    backLabel: 'Retour',
    footerBottom: 60,
    footer: SupportButton(
      label: 'J’ai toujours besoin d’aide',
      kind: SupportButtonKind.outline,
      onTap: () => context.push(HelpRoutes.contact),
    ),
    children: [
      const SizedBox(height: 12),
      Text(
        article.theme.title.toUpperCase(),
        style: ccText(
          11,
          13.9,
          weight: FontWeight.w700,
          color: NexusColors.brandCobalt,
        ),
      ),
      const SizedBox(height: 14.1),
      ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 65.6),
        child: Semantics(
          header: true,
          child: Text(
            article.title,
            style: ccText(26, 32.8, weight: FontWeight.w700, display: true),
          ),
        ),
      ),
      const SizedBox(height: 8.4),
      const _Mark(),
      const SizedBox(height: 20),
      ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 32.8),
        child: Text(article.summary, style: _secondary(13, 16.4)),
      ),
      const SizedBox(height: 28.2),
      // « Important » 342 × 89 : Blue Soft, accent Cobalt 3 px, titre (16, 11), texte (16, 34).
      ClipRRect(
        borderRadius: BorderRadius.circular(9),
        child: Container(
          constraints: const BoxConstraints(minHeight: 89),
          width: double.infinity,
          decoration: const BoxDecoration(
            color: NexusColors.surfaceBlueSoft,
            border: Border(
              left: BorderSide(color: NexusColors.brandCobalt, width: 3),
            ),
          ),
          padding: const EdgeInsets.fromLTRB(13, 11, 16, 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Important',
                style: ccText(13, 16.4, weight: FontWeight.w700),
              ),
              const SizedBox(height: 6.6),
              Text(
                'Ne communiquez jamais votre mot de passe ou vos codes de récupération.',
                style: _secondary(12, 15.1),
              ),
            ],
          ),
        ),
      ),
      const SizedBox(height: 27),
      for (final (index, step) in article.steps.indexed) ...[
        if (index > 0) const SizedBox(height: 7),
        _Step(number: index + 1, step: step),
      ],
    ],
  );
}

/// Étape 342 × 96 : pastille 32, titre 14/17.6 (45, 0), texte 12/15.1 (45, 25), filet (45, 92).
class _Step extends StatelessWidget {
  const _Step({required this.number, required this.step});
  final int number;
  final HelpStep step;

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    label: 'Étape $number',
    child: ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 96),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 32,
            height: 32,
            alignment: Alignment.center,
            decoration: const BoxDecoration(
              color: NexusColors.surfaceBlueSoft,
              shape: BoxShape.circle,
            ),
            child: Text(
              '$number',
              style: ccText(
                13,
                16.4,
                weight: FontWeight.w700,
                color: NexusColors.brandCobalt,
              ),
            ),
          ),
          const SizedBox(width: 13),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  step.title,
                  style: ccText(14, 17.6, weight: FontWeight.w700),
                ),
                const SizedBox(height: 7.4),
                ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 67),
                  child: Text(step.text, style: _secondary(12, 15.1)),
                ),
                _rule,
                const SizedBox(height: 3),
              ],
            ),
          ),
        ],
      ),
    ),
  );
}

/// Maquettes results (7796:5282), empty (7796:5314), publicResults, publicEmpty : la saisie filtre
/// réellement les articles visibles ; ouverte depuis l'accueil avec la requête (`?q=`).
class HelpSearchScreen extends StatefulWidget {
  const HelpSearchScreen({super.key, this.query = ''});
  final String query;

  @override
  State<HelpSearchScreen> createState() => _HelpSearchScreenState();
}

class _HelpSearchScreenState extends State<HelpSearchScreen> {
  late final _query = TextEditingController(text: widget.query);

  @override
  void dispose() {
    _query.dispose();
    super.dispose();
  }

  // La saisie filtre sur place (l'adresse garde la requête d'ouverture).
  void _changed(String _) => setState(() {});

  @override
  Widget build(BuildContext context) => _ModeGate(
    builder: (context, isPublic) {
      final query = _query.text.trim();
      final results = searchHelp(query, isPublic: isPublic);
      void open(HelpArticle a) => context.push(HelpRoutes.article(a));
      return SupportScaffold(
        onBack: () => _backToHelp(context),
        backLabel: 'Retour',
        footerBottom: 60,
        footer: SupportButton(
          label: 'Retour au centre d’aide',
          kind: SupportButtonKind.outline,
          onTap: () => context.go(HelpRoutes.home),
        ),
        children: [
          const SizedBox(height: 14),
          Semantics(
            header: true,
            child: Text(
              'Recherche',
              style: ccText(28, 35.3, weight: FontWeight.w700, display: true),
            ),
          ),
          const SizedBox(height: 17.7),
          _SearchField(
            controller: _query,
            active: true,
            autofocus: widget.query.isEmpty,
            onChanged: _changed,
            onClear: () {
              _query.clear();
              _changed('');
            },
          ),
          if (query.isNotEmpty && results.isNotEmpty) ...[
            const SizedBox(height: 35),
            Semantics(
              liveRegion: true,
              child: Text(
                '${results.length} ${results.length > 1 ? 'RÉSULTATS' : 'RÉSULTAT'}'
                ' POUR « ${query.toUpperCase()} »',
                style: _label(),
              ),
            ),
            const SizedBox(height: 18.1),
            for (final (i, a) in results.indexed) ...[
              if (i > 0) const SizedBox(height: 10),
              _ArticleRow(title: a.title, onTap: () => open(a)),
            ],
          ] else if (query.isNotEmpty) ...[
            const SizedBox(height: 52),
            Center(
              child: SvgPicture.asset(HelpAssets.empty, width: 70, height: 70),
            ),
            const SizedBox(height: 16),
            Semantics(
              liveRegion: true,
              child: SizedBox(
                width: double.infinity,
                child: Text(
                  'Aucun résultat',
                  textAlign: TextAlign.center,
                  style: ccText(
                    22,
                    27.7,
                    weight: FontWeight.w700,
                    display: true,
                  ),
                ),
              ),
            ),
            const SizedBox(height: 7.3),
            SizedBox(
              width: double.infinity,
              child: Text(
                'Essayez un autre mot-clé ou consultez les suggestions.',
                textAlign: TextAlign.center,
                style: _secondary(12, 15.1),
              ),
            ),
            const SizedBox(height: 55.9),
            Text('SUGGESTIONS', style: _label()),
            const SizedBox(height: 17.1),
            for (final (i, a) in HelpArticle.frequent.indexed) ...[
              if (i > 0) const SizedBox(height: 10),
              _ArticleRow(title: a.title, onTap: () => open(a)),
            ],
          ],
        ],
      );
    },
  );
}

/// Gabarit centré des maquettes contact, publiccontact et offline : illustration 120 (y 126),
/// titre Sora 23 (270), chapô (307), carte 342 × 164 (351), confidentialité 342 × 76 (536).
class _CenteredView extends StatelessWidget {
  const _CenteredView({
    required this.illustration,
    required this.title,
    required this.lead,
    required this.card,
    required this.footer,
  });
  final String illustration;
  final String title;
  final String lead;
  final Widget card;
  final Widget footer;

  @override
  Widget build(BuildContext context) => SupportScaffold(
    onBack: () => _backToHelp(context),
    backLabel: 'Retour',
    footerBottom: 78,
    footer: footer,
    children: [
      const SizedBox(height: 32),
      Center(child: SvgPicture.asset(illustration, width: 120, height: 120)),
      const SizedBox(height: 24),
      SizedBox(
        width: double.infinity,
        child: Semantics(
          header: true,
          child: Text(
            title,
            textAlign: TextAlign.center,
            style: ccText(23, 29, weight: FontWeight.w700, display: true),
          ),
        ),
      ),
      const SizedBox(height: 8),
      SizedBox(
        width: double.infinity,
        child: Text(
          lead,
          textAlign: TextAlign.center,
          style: _secondary(13, 16.4),
        ),
      ),
      const SizedBox(height: 27.6),
      card,
      const SizedBox(height: 21),
      Container(
        width: double.infinity,
        constraints: const BoxConstraints(minHeight: 76),
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
        decoration: BoxDecoration(
          color: NexusColors.surfacePorcelain,
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Confidentialité',
              style: ccText(13, 16.4, weight: FontWeight.w700),
            ),
            const SizedBox(height: 7.6),
            Text(
              'Ne transmettez jamais votre mot de passe au service d’assistance.',
              style: _secondary(12, 15.1),
            ),
          ],
        ),
      ),
    ],
  );
}

/// Carte « Option » 342 × 164 : titre 16 (16, 16), texte (16, 46), bouton 310 × 44 (16, 108).
class _OptionCard extends StatelessWidget {
  const _OptionCard({
    required this.title,
    required this.text,
    required this.button,
  });
  final String title;
  final String text;
  final Widget button;

  @override
  Widget build(BuildContext context) => Container(
    height: 164,
    decoration: BoxDecoration(
      color: NexusColors.surfaceWhite,
      borderRadius: BorderRadius.circular(12),
      border: Border.all(color: NexusColors.borderSubtle),
    ),
    child: Stack(
      children: [
        Positioned(
          left: 15,
          right: 15,
          top: 15,
          child: Text(title, style: ccText(16, 20.2, weight: FontWeight.w700)),
        ),
        Positioned(
          left: 15,
          right: 15,
          top: 45,
          child: Text(text, style: _secondary(13, 16.4)),
        ),
        Positioned(left: 15, right: 15, top: 107, child: button),
      ],
    ),
  );
}

/// « Canal d'assistance autorisé » : aucune coordonnée publique n'est configurée (bouton inactif).
const _publicChannel = _OptionCard(
  title: 'Canal d’assistance autorisé',
  text: 'Les coordonnées doivent être configurées par CAMPUS CONNECT.',
  button: _DisabledChannel(),
);

class _DisabledChannel extends StatelessWidget {
  const _DisabledChannel();
  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    enabled: false,
    label: 'Canal non configuré',
    excludeSemantics: true,
    child: Container(
      height: 44,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: NexusColors.surfacePorcelain,
        borderRadius: BorderRadius.circular(11),
      ),
      child: Text(
        'Canal non configuré',
        style: ccText(
          13,
          16.4,
          weight: FontWeight.w700,
          color: NexusColors.textSecondary,
        ),
      ),
    ),
  );
}

/// Maquettes contact (7796:5116) et publiccontact (7807:5504).
class HelpContactScreen extends StatelessWidget {
  const HelpContactScreen({super.key});

  @override
  Widget build(BuildContext context) => _ModeGate(
    builder: (context, isPublic) => isPublic
        ? _CenteredView(
            illustration: HelpAssets.contact,
            title: 'Contact public',
            lead: 'Utilisez un canal public approuvé.',
            card: _publicChannel,
            footer: SupportButton(
              label: 'Se connecter',
              kind: SupportButtonKind.outline,
              onTap: () => context.go(AuthRoutes.login),
            ),
          )
        : _CenteredView(
            illustration: HelpAssets.contact,
            title: 'Contacter l’assistance',
            lead: 'Contactez le service habilité.',
            card: _OptionCard(
              title: 'Nouvelle demande d’aide',
              text: 'Décrivez votre difficulté dans une demande.',
              button: SupportButton(
                label: 'Créer une demande',
                height: 44,
                onTap: () => context.push(AccountRoutes.newTicket),
              ),
            ),
            footer: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                SupportButton(
                  label: 'Consulter mes tickets',
                  kind: SupportButtonKind.plain,
                  height: 44,
                  onTap: () => context.push(AccountRoutes.tickets),
                ),
                const SizedBox(height: 19),
                SupportButton(
                  label: 'Retour au centre d’aide',
                  kind: SupportButtonKind.outline,
                  onTap: () => context.go(HelpRoutes.home),
                ),
              ],
            ),
          ),
  );
}

/// Maquette offline (7796:5088) : le serveur ne répond pas, « Réessayer » relance la vérification.
class _Unavailable extends StatelessWidget {
  const _Unavailable({required this.onRetry});
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => _CenteredView(
    illustration: HelpAssets.unavailable,
    title: 'Centre indisponible',
    lead: 'Le centre d’aide ne répond pas actuellement.',
    card: _publicChannel,
    footer: SupportButton(label: 'Réessayer', onTap: onRetry),
  );
}
