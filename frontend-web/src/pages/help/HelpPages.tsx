import { useEffect, useId, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { Link, Navigate, useNavigate, useParams, useSearchParams } from 'react-router'
import arrowIcon from '@/assets/help/fleche.svg'
import bookIcon from '@/assets/help/livre.svg'
import contactIllustration from '@/assets/help/contact.svg'
import emptyIcon from '@/assets/help/aucun-resultat.svg'
import searchIcon from '@/assets/help/recherche.svg'
import unavailableIllustration from '@/assets/help/indisponible.svg'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import { authRoutes } from '@/components/navigation/authRoutes'
import {
  POPULAR_ARTICLES,
  SUGGESTED_ARTICLES,
  articleBySlug,
  articleOfTheme,
  helpPaths,
  searchArticles,
  themeBySlug,
  themeOf,
  visibleArticles,
  visibleThemes,
  type HelpArticle,
  type HelpTheme,
  type HelpThemeId,
} from './content'
import { useHelp } from './helpContext'
import h from './help.module.css'

const PLACEHOLDER = 'Rechercher un article, une question…'

function useTitle(title: string) {
  useEffect(() => {
    document.title = `${title} · CAMPUS CONNECT`
  }, [title])
}

/** Thème : page du thème (connecté) ; sans connexion, son article (maquette public → public-account). */
function themeTarget(theme: HelpTheme, isPublic: boolean): string {
  return isPublic ? helpPaths.article(articleOfTheme(theme.id)) : helpPaths.theme(theme)
}

/**
 * Champ de recherche « Rechercher un article, une question… ». Entrée : ouvre « Recherche dans l'aide »
 * (`/aide/recherche?q=`). Variantes : accueil 860 × 60, en-tête des pages thème et article 360 × 60.
 */
function SearchBox({ variant }: { variant: 'hero' | 'compact' }) {
  const navigate = useNavigate()
  const [query, setQuery] = useState('')
  const submit = (event: FormEvent) => {
    event.preventDefault()
    if (query.trim()) navigate(helpPaths.search(query.trim()))
  }
  return (
    <form
      role="search"
      className={`${h.search} ${variant === 'hero' ? h.searchHero : h.searchCompact}`}
      onSubmit={submit}
    >
      <img src={searchIcon} alt="" width={22} height={22} />
      <input
        type="search"
        aria-label="Rechercher dans l’aide"
        placeholder={PLACEHOLDER}
        value={query}
        onChange={(event) => setQuery(event.target.value)}
        enterKeyHint="search"
      />
    </form>
  )
}

/** Ligne « Ligne article » 550 × 52 : livre 20, titre 14/17.6, flèche 18, filet. */
function ArticleRow({ article }: { article: HelpArticle }) {
  return (
    <li>
      <Link to={helpPaths.article(article)} className={h.articleRow}>
        <img src={bookIcon} alt="" width={20} height={20} className={h.articleBook} />
        <span className={h.articleTitle}>{article.title}</span>
        <img src={arrowIcon} alt="" width={18} height={18} className={h.articleArrow} />
      </Link>
    </li>
  )
}

/** « Vous avez encore besoin d'aide ? » (Porcelain, 566 ou 630 de large). */
function ContactCard({ isPublic, wide }: { isPublic: boolean; wide?: boolean }) {
  return (
    <aside className={`${h.contactCard} ${wide ? h.contactCardWide : ''}`}>
      <h2>Vous avez encore besoin d’aide ?</h2>
      <p>
        {isPublic
          ? 'Consultez les options publiques autorisées.'
          : 'Contactez le service d’assistance habilité.'}
      </p>
      <Link to={helpPaths.contact} className={`${h.primary} ${h.contactButton}`}>
        {isPublic ? 'Options de contact' : 'Contacter l’assistance'}
      </Link>
    </aside>
  )
}

/** Maquettes home (7796:10697) et public (7796:10778). */
export function HelpHomePage() {
  const { isPublic } = useHelp()
  useTitle('Centre d’aide')
  const themes = visibleThemes(isPublic)
  const popular = visibleArticles(POPULAR_ARTICLES, isPublic)
  return (
    <div className={h.home}>
      <p className={h.kicker}>CENTRE D’AIDE</p>
      <h1 className={h.heroTitle}>Comment pouvons-nous vous aider ?</h1>
      <p className={h.heroLead}>
        {isPublic
          ? 'Consultez les ressources publiques disponibles.'
          : 'Consultez nos guides et trouvez une réponse à vos questions.'}
      </p>
      <SearchBox variant="hero" />
      <span className={h.heroMark} aria-hidden="true" />
      <div className={h.columns}>
        <section className={h.themesCol} aria-labelledby="help-themes">
          <h2 id="help-themes" className={h.colTitle}>
            Parcourir par thème
          </h2>
          <ul className={h.list}>
            {themes.map((theme) => (
              <li key={theme.id}>
                <Link to={themeTarget(theme, isPublic)} className={h.themeRow}>
                  <span className={h.themeTile} aria-hidden="true">
                    <img src={theme.icon} alt="" width={24} height={24} />
                  </span>
                  <span className={h.themeTitle}>{theme.title}</span>
                  <span className={h.themeDescription}>{theme.description}</span>
                  <img src={arrowIcon} alt="" width={18} height={18} className={h.themeArrow} />
                </Link>
              </li>
            ))}
          </ul>
        </section>
        <span className={h.columnRule} aria-hidden="true" />
        <section className={h.popularCol} aria-labelledby="help-popular">
          <h2 id="help-popular" className={h.colTitlePopular}>
            Articles populaires
          </h2>
          <ul className={h.list}>
            {popular.map((article) => (
              <ArticleRow key={article.id} article={article} />
            ))}
          </ul>
          <ContactCard isPublic={isPublic} />
        </section>
      </div>
    </div>
  )
}

/** Bandeau des pages thème et article : « Centre d'aide / … » et recherche 360 × 60. */
function Breadcrumb({ trail }: { trail: string }) {
  return (
    <div className={h.crumbBar}>
      <nav aria-label="Fil d’Ariane" className={h.crumbs}>
        <Link to={helpPaths.home} className={h.crumbHome}>
          Centre d’aide
        </Link>
        <span className={h.crumbTrail}>/&nbsp;&nbsp;{trail}</span>
      </nav>
      <SearchBox variant="compact" />
    </div>
  )
}

/** « CATÉGORIES D'AIDE » : thème actif Blue Soft avec filet Cobalt de 3 px. */
function ThemeNav({ active, isPublic }: { active: HelpThemeId; isPublic: boolean }) {
  return (
    <nav className={h.sideNav} aria-labelledby="help-categories">
      <p id="help-categories" className={h.sideTitle}>
        CATÉGORIES D’AIDE
      </p>
      <ul className={h.list}>
        {visibleThemes(isPublic).map((theme) => (
          <li key={theme.id}>
            <Link
              to={themeTarget(theme, isPublic)}
              className={h.sideItem}
              aria-current={theme.id === active ? 'page' : undefined}
            >
              {theme.title}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  )
}

/** Maquettes cat-account (54621:10525), cat-security, cat-attachment, cat-technical. */
export function HelpThemePage() {
  const { isPublic } = useHelp()
  const { theme: slug } = useParams()
  const theme = themeBySlug(slug)
  useTitle(theme?.title ?? 'Centre d’aide')
  // Pas de page thème sans connexion : la maquette public mène directement à l'article.
  if (!theme) return <Navigate to={helpPaths.home} replace />
  if (isPublic) return <Navigate to={themeTarget(theme, true)} replace />
  const articles = visibleArticles([theme.id], false)
  return (
    <div className={h.frame}>
      <Breadcrumb trail={theme.title} />
      <div className={h.body}>
        <ThemeNav active={theme.id} isPublic={false} />
        <span className={h.sideRule} aria-hidden="true" />
        <div className={h.themeContent}>
          <img src={theme.tile} alt="" width={52} height={52} />
          <h1 className={h.themeHeading}>{theme.title}</h1>
          <span className={h.themeMark} aria-hidden="true" />
          <p className={h.themeLead}>Retrouvez les guides et les réponses concernant ce thème.</p>
          <h2 className={h.label} id="help-available">
            ARTICLES DISPONIBLES
          </h2>
          <ul className={`${h.list} ${h.themeArticles}`} aria-labelledby="help-available">
            {articles.map((article) => (
              <ArticleRow key={article.id} article={article} />
            ))}
          </ul>
          <ContactCard isPublic={false} wide />
        </div>
      </div>
    </div>
  )
}

/** Maquettes account (7796:10901), security, attachment, technical, public-account, public-technical. */
export function HelpArticlePage() {
  const { isPublic } = useHelp()
  const { article: slug } = useParams()
  const article = articleBySlug(slug)
  const [current, setCurrent] = useState(0)
  const stepIds = useId()
  useTitle(article?.title ?? 'Centre d’aide')
  if (!article || (isPublic && !themeOf(article.theme).isPublic)) {
    return <Navigate to={helpPaths.home} replace />
  }
  const theme = themeOf(article.theme)
  return (
    <div className={h.frame}>
      <Breadcrumb trail={`${theme.title}  /  Article`} />
      <div className={h.body}>
        <ThemeNav active={theme.id} isPublic={isPublic} />
        <span className={h.sideRule} aria-hidden="true" />
        <article className={h.article}>
          <p className={h.articleKicker}>{theme.title.toUpperCase()}</p>
          <h1 className={h.articleHeading}>{article.title}</h1>
          <span className={h.articleMark} aria-hidden="true" />
          <p className={h.articleSummary}>{article.summary}</p>
          <div className={h.important}>
            <p className={h.importantTitle}>Important</p>
            <p className={h.importantText}>
              Ne communiquez jamais votre mot de passe ou vos codes de récupération.
            </p>
          </div>
          <ol className={h.steps}>
            {article.steps.map((step, index) => (
              <li key={step.title} id={`${stepIds}-${index}`} className={h.step}>
                <span className={h.stepNumber} aria-hidden="true">
                  {index + 1}
                </span>
                <h2 className={h.stepTitle}>{step.title}</h2>
                <p className={h.stepText}>{step.text}</p>
              </li>
            ))}
          </ol>
          <Link to={helpPaths.contact} className={`${h.outline} ${h.stillButton}`}>
            J’ai toujours besoin d’aide
          </Link>
        </article>
        <span className={h.tocRule} aria-hidden="true" />
        <nav className={h.toc} aria-labelledby="help-toc">
          <p id="help-toc" className={h.tocTitle}>
            DANS CET ARTICLE
          </p>
          <ul className={h.list}>
            {article.steps.map((step, index) => (
              <li key={step.title}>
                <a
                  href={`#${stepIds}-${index}`}
                  className={h.tocItem}
                  aria-current={index === current ? 'true' : undefined}
                  onClick={(event) => {
                    event.preventDefault()
                    setCurrent(index)
                    document
                      .getElementById(`${stepIds}-${index}`)
                      ?.scrollIntoView({ block: 'center', behavior: 'smooth' })
                  }}
                >
                  {step.title}
                </a>
              </li>
            ))}
          </ul>
        </nav>
      </div>
    </div>
  )
}

/**
 * Maquettes results (7796:10839), empty (7796:10863), publicResults et publicEmpty : la saisie filtre
 * réellement les articles visibles (titre, résumé, étapes, thème), l'URL garde la requête (`?q=`).
 */
export function HelpSearchPage() {
  const { isPublic } = useHelp()
  const [params, setParams] = useSearchParams()
  const query = params.get('q') ?? ''
  const input = useRef<HTMLInputElement>(null)
  useTitle('Recherche dans l’aide')
  const results = searchArticles(query, isPublic)
  const hasQuery = query.trim() !== ''

  const update = (value: string) => setParams(value ? { q: value } : {}, { replace: true })

  return (
    <div className={h.searchPage}>
      <Link to={helpPaths.home} className={h.searchHome}>
        Centre d’aide
      </Link>
      <h1 className={h.searchTitle}>Recherche dans l’aide</h1>
      <form
        role="search"
        className={`${h.search} ${h.searchWide}`}
        onSubmit={(event) => event.preventDefault()}
      >
        <img src={searchIcon} alt="" width={22} height={22} />
        <input
          ref={input}
          type="search"
          aria-label="Rechercher dans l’aide"
          placeholder={PLACEHOLDER}
          value={query}
          onChange={(event) => update(event.target.value)}
          enterKeyHint="search"
          autoFocus={!hasQuery}
        />
        {query ? (
          <button
            type="button"
            className={h.clear}
            aria-label="Effacer la recherche"
            onClick={() => {
              update('')
              input.current?.focus()
            }}
          >
            ×
          </button>
        ) : null}
      </form>

      <div aria-live="polite">
        {!hasQuery ? null : results.length > 0 ? (
          <>
            <p className={h.count}>
              {results.length} {results.length > 1 ? 'RÉSULTATS' : 'RÉSULTAT'} POUR «&nbsp;
              {query.trim().toUpperCase()}&nbsp;»
            </p>
            <ul className={`${h.list} ${h.resultList}`}>
              {results.map((article) => (
                <ArticleRow key={article.id} article={article} />
              ))}
            </ul>
          </>
        ) : (
          <>
            <div className={h.empty}>
              <img src={emptyIcon} alt="" width={70} height={70} />
              <h2>Aucun résultat</h2>
              <p>Essayez un autre mot-clé ou consultez les suggestions.</p>
            </div>
            <h2 className={`${h.label} ${h.suggestLabel}`}>SUGGESTIONS</h2>
            <ul className={`${h.list} ${h.resultList}`}>
              {visibleArticles(SUGGESTED_ARTICLES, isPublic).map((article) => (
                <ArticleRow key={article.id} article={article} />
              ))}
            </ul>
          </>
        )}
      </div>

      <Link to={helpPaths.home} className={`${h.outline} ${h.searchBack}`}>
        Retour au centre d’aide
      </Link>
    </div>
  )
}

/** Gabarit centré 760 des maquettes contact, publiccontact et offline. */
function CenteredPage({
  illustration,
  title,
  lead,
  children,
}: {
  illustration: string
  title: string
  lead: string
  children: ReactNode
}) {
  return (
    <div className={h.centered}>
      <Link to={helpPaths.home} className={h.centeredHome}>
        Centre d’aide
      </Link>
      <div className={h.centeredCol}>
        <img src={illustration} alt="" width={90} height={90} className={h.illustration} />
        <h1 className={h.centeredTitle}>{title}</h1>
        <p className={h.centeredLead}>{lead}</p>
        {children}
      </div>
    </div>
  )
}

/** « Canal d'assistance autorisé » : aucune coordonnée publique n'est configurée (bouton inactif). */
function PublicChannel() {
  return (
    <section className={h.option}>
      <h2>Canal d’assistance autorisé</h2>
      <p>Les coordonnées doivent être configurées par CAMPUS CONNECT.</p>
      <button type="button" className={h.optionDisabled} disabled>
        Canal non configuré
      </button>
    </section>
  )
}

function Privacy() {
  return (
    <section className={h.privacy}>
      <h2>Confidentialité</h2>
      <p>Ne transmettez jamais votre mot de passe au service d’assistance.</p>
    </section>
  )
}

/** Maquettes contact (7796:10679) et publiccontact (54621:10915). */
export function HelpContactPage() {
  const { isPublic, rememberPage } = useHelp()
  useTitle(isPublic ? 'Options de contact public' : 'Contacter l’assistance')
  if (isPublic) {
    return (
      <CenteredPage
        illustration={contactIllustration}
        title="Options de contact public"
        lead="Utilisez un canal public approuvé."
      >
        <PublicChannel />
        <Privacy />
        <Link
          to={authRoutes.login}
          onClick={rememberPage}
          className={`${h.outline} ${h.centeredButton} ${h.centeredButtonAlone}`}
        >
          Se connecter
        </Link>
      </CenteredPage>
    )
  }
  return (
    <CenteredPage
      illustration={contactIllustration}
      title="Contacter l’assistance"
      lead="Contactez le service habilité."
    >
      <section className={h.option}>
        <h2>Nouvelle demande d’aide</h2>
        <p>Décrivez votre difficulté dans une demande.</p>
        <Link to={accountRoutes.newTicket} className={`${h.primary} ${h.optionButton}`}>
          Créer une demande
        </Link>
      </section>
      <Privacy />
      <Link to={accountRoutes.tickets} className={h.ticketsLink}>
        Consulter mes tickets
      </Link>
      <Link to={helpPaths.home} className={`${h.outline} ${h.centeredButton}`}>
        Retour au centre d’aide
      </Link>
    </CenteredPage>
  )
}

/** Maquette offline (7796:10659) : le serveur ne répond pas, « Réessayer » relance la vérification. */
export function HelpUnavailable({ onRetry }: { onRetry: () => void }) {
  useTitle('Centre indisponible')
  return (
    <CenteredPage
      illustration={unavailableIllustration}
      title="Centre indisponible"
      lead="Le centre d’aide ne répond pas actuellement."
    >
      <PublicChannel />
      <Privacy />
      <button
        type="button"
        className={`${h.primary} ${h.centeredButton} ${h.centeredButtonAlone}`}
        onClick={onRetry}
      >
        Réessayer
      </button>
    </CenteredPage>
  )
}
