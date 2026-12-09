import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../auth/data/auth_repository.dart';

/// ACC-11 Centre d'aide et contact, mobile : contenu STATIQUE repris mot pour mot des maquettes
/// « Mobile/Commun/ACC-11/V2/* » (section 7796:5065). Aucune API d'aide n'existe : rien n'est ajouté
/// aux thèmes et articles des maquettes (KNOWN_ISSUES §M). La recherche filtre réellement ce contenu.
enum HelpTheme {
  account(
    slug: 'compte-et-connexion',
    title: 'Compte et connexion',
    description: 'Identifiants et récupération',
    icon: HelpAssets.user,
    tile: HelpAssets.themeAccount,
    isPublic: true,
  ),
  security(
    slug: 'securite-du-compte',
    title: 'Sécurité du compte',
    description: 'Mot de passe et sessions',
    icon: HelpAssets.shield,
    tile: HelpAssets.themeSecurity,
    isPublic: false,
  ),
  attachment(
    slug: 'rattachement',
    title: 'Rattachement',
    description: 'Établissement et suivi',
    icon: HelpAssets.book,
    tile: HelpAssets.themeAttachment,
    isPublic: false,
  ),
  technical(
    slug: 'assistance-technique',
    title: 'Assistance technique',
    description: 'Incidents et connexion',
    icon: HelpAssets.phone,
    tile: HelpAssets.themeTechnical,
    isPublic: true,
  );

  const HelpTheme({
    required this.slug,
    required this.title,
    required this.description,
    required this.icon,
    required this.tile,
    required this.isPublic,
  });

  final String slug;
  final String title;
  final String description;

  /// Icône 23 de la ligne « PARCOURIR PAR CATÉGORIE » (tuile Blue Soft 43).
  final String icon;

  /// Tuile 56 de l'en-tête de la page thème.
  final String tile;

  /// Visible sans connexion (maquette « public » : Compte et connexion, Assistance technique).
  final bool isPublic;

  static HelpTheme? bySlug(String? slug) {
    for (final t in values) {
      if (t.slug == slug) return t;
    }
    return null;
  }

  static List<HelpTheme> visible({required bool isPublic}) =>
      values.where((t) => !isPublic || t.isPublic).toList();
}

abstract final class HelpAssets {
  static const search = 'assets/help/recherche.svg';
  static const arrow = 'assets/help/fleche.svg';
  static const book = 'assets/help/livre.svg';
  static const user = 'assets/help/compte.svg';
  static const shield = 'assets/help/securite.svg';
  static const phone = 'assets/help/telephone.svg';
  static const empty = 'assets/help/aucun-resultat.svg';
  static const themeAccount = 'assets/help/theme-compte.svg';
  static const themeSecurity = 'assets/help/theme-securite.svg';
  static const themeAttachment = 'assets/help/theme-rattachement.svg';
  static const themeTechnical = 'assets/help/theme-technique.svg';
  static const contact = 'assets/help/contact.svg';
  static const unavailable = 'assets/help/indisponible.svg';
}

class HelpStep {
  const HelpStep(this.title, this.text);
  final String title;
  final String text;
}

/// Un article par thème (« ARTICLES D'AIDE » n'en liste qu'un).
enum HelpArticle {
  account(
    slug: 'recuperer-mon-mot-de-passe',
    theme: HelpTheme.account,
    title: 'Comment récupérer mon mot de passe ?',
    shortTitle: 'Récupérer mon compte',
    summary: 'Retrouvez l’accès à votre compte grâce au parcours sécurisé de récupération.',
    steps: [
      HelpStep('Depuis la connexion', 'Sélectionnez « Mot de passe oublié ».'),
      HelpStep(
        'Identifiez votre compte',
        'Renseignez les informations demandées dans le parcours sécurisé.',
      ),
      HelpStep(
        'Nouveau mot de passe',
        'Suivez les instructions de récupération pour retrouver votre accès.',
      ),
    ],
  ),
  security(
    slug: 'gerer-mes-appareils-connectes',
    theme: HelpTheme.security,
    title: 'Comment gérer mes appareils connectés ?',
    shortTitle: 'Comment gérer mes appareils connectés ?',
    summary:
        'Gardez le contrôle sur les appareils et les accès de votre compte.',
    steps: [
      HelpStep(
        'Ouvrir la sécurité',
        'Accédez aux paramètres de sécurité du compte.',
      ),
      HelpStep(
        'Consulter vos sessions',
        'Vérifiez les appareils et leur dernière activité disponible.',
      ),
      HelpStep(
        'Révoquer une session',
        'Fermez une session inconnue. En cas d’échec, suivez le message affiché.',
      ),
    ],
  ),
  attachment(
    slug: 'suivre-mon-rattachement',
    theme: HelpTheme.attachment,
    title: 'Comment suivre mon rattachement ?',
    shortTitle: 'Comment suivre mon rattachement ?',
    summary: 'Consultez le suivi de votre demande auprès de l’établissement.',
    steps: [
      HelpStep('Consulter le suivi', 'Retrouvez le statut de votre demande.'),
      HelpStep(
        'Vérification',
        'Le service habilité vérifie les informations du dossier.',
      ),
      HelpStep(
        'Droits d’accès',
        'Suivez les instructions affichées selon votre statut.',
      ),
    ],
  ),
  technical(
    slug: 'resoudre-un-probleme-de-connexion',
    theme: HelpTheme.technical,
    title: 'Résoudre un problème de connexion',
    shortTitle: 'Résoudre un problème de connexion',
    summary: 'Vérifiez le réseau et les informations affichées par le service.',
    steps: [
      HelpStep('Vérifier le réseau', 'Contrôlez votre connexion Internet.'),
      HelpStep(
        'Relancer la page',
        'Consultez le message d’erreur ou de maintenance.',
      ),
      HelpStep(
        'Demander de l’aide',
        'Utilisez uniquement un canal d’assistance autorisé.',
      ),
    ],
  );

  const HelpArticle({
    required this.slug,
    required this.theme,
    required this.title,
    required this.shortTitle,
    required this.summary,
    required this.steps,
  });

  final String slug;
  final HelpTheme theme;
  final String title;

  /// Libellé de « QUESTIONS FRÉQUENTES » (« Récupérer mon compte » pour l'article du compte).
  final String shortTitle;
  final String summary;
  final List<HelpStep> steps;

  static HelpArticle? bySlug(String? slug) {
    for (final a in values) {
      if (a.slug == slug) return a;
    }
    return null;
  }

  static HelpArticle ofTheme(HelpTheme theme) =>
      values.firstWhere((a) => a.theme == theme);

  /// « QUESTIONS FRÉQUENTES » (home et public) et « SUGGESTIONS » (empty) : compte, technique.
  static const frequent = [account, technical];
}

String _normalize(String text) {
  const from = 'àâäáãåçéèêëíìîïñóòôöõúùûüýÿœæ';
  const to = 'aaaaaaceeeeiiiinooooouuuuyyoa';
  final buffer = StringBuffer();
  for (final rune in text.toLowerCase().runes) {
    final c = String.fromCharCode(rune);
    final i = from.indexOf(c);
    buffer.write(
      i >= 0
          ? to[i]
          : (c == '’' || c == '\'')
          ? ' '
          : c,
    );
  }
  return buffer.toString();
}

/// Recherche plein texte : chaque mot saisi doit figurer dans le titre, le résumé, les étapes, le
/// thème ou sa description. « connexion » donne les deux articles de la maquette results.
List<HelpArticle> searchHelp(String query, {required bool isPublic}) {
  final words = _normalize(query)
      .split(RegExp('[^a-z0-9]+'))
      .where((w) => w.isNotEmpty)
      .toList();
  if (words.isEmpty) return const [];
  return HelpArticle.values.where((article) {
    if (isPublic && !article.theme.isPublic) return false;
    final haystack = _normalize(
      [
        article.title,
        article.summary,
        for (final s in article.steps) ...[s.title, s.text],
        article.theme.title,
        article.theme.description,
      ].join(' '),
    );
    return words.every(haystack.contains);
  }).toList();
}

/// Routes mobiles d'ACC-11 (Web : `/aide…`).
abstract final class HelpRoutes {
  static const home = '/m/aide';
  static const searchPath = '/m/aide/recherche';
  static String search(String q) =>
      Uri(path: searchPath, queryParameters: {'q': q}).toString();
  static const themePattern = '/m/aide/themes/:theme';
  static String theme(HelpTheme t) => '/m/aide/themes/${t.slug}';
  static const articlePattern = '/m/aide/articles/:article';
  static String article(HelpArticle a) => '/m/aide/articles/${a.slug}';
  static const contact = '/m/aide/contact';
}

/// Mode du centre d'aide : connecté, public (sans session valide) ou indisponible (pas de réponse).
enum HelpMode { member, public, offline }

final helpModeProvider = FutureProvider.autoDispose<HelpMode>((ref) async {
  final auth = ref.watch(authRepositoryProvider);
  if (!await auth.hasToken()) return HelpMode.public;
  try {
    await auth.me();
    return HelpMode.member;
  } on ApiException catch (error) {
    return error.kind == ApiErrorKind.unauthenticated
        ? HelpMode.public
        : HelpMode.offline;
  } catch (_) {
    return HelpMode.offline;
  }
});
