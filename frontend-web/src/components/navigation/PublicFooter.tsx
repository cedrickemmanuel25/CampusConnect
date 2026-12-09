import { Link, useLocation } from 'react-router'
import logo from '@/assets/brand/logo-horizontal.svg'
import { Container } from '@/components/ui/Container'
import { inPageTarget, scrollToSection } from './inPageSections'
import { publicRoutes } from './publicRoutes'
import styles from './PublicFooter.module.css'

type FooterLink = { label: string; to: string }

/*
 * Colonnes du pied de page public (« SECTION|footer » / « Pied de page public »).
 * Masqués sur décision du porteur (2026-12-07) :
 * - « Vérifier un document officiel » : PUB-07 non maquetté (lot E) ;
 * - bloc « CAMPUS CONNECT sur mobile » et badges des magasins : application non publiée.
 */
const COLUMNS: { title: string; links: FooterLink[] }[] = [
  {
    title: 'Explorer',
    links: [
      { label: 'Accueil', to: publicRoutes.home },
      { label: 'Fonctionnalités', to: publicRoutes.features },
      { label: 'Établissements participants', to: publicRoutes.institutions },
      { label: 'À propos', to: publicRoutes.about },
    ],
  },
  {
    title: 'Ressources',
    links: [
      { label: 'Aide publique', to: publicRoutes.help },
      { label: 'Questions fréquentes', to: publicRoutes.help },
    ],
  },
  {
    title: 'Institution',
    links: [
      { label: 'Contact et démonstration', to: publicRoutes.contact },
      { label: 'Mentions légales', to: publicRoutes.legalNotice },
      { label: 'Confidentialité et conditions', to: publicRoutes.privacy },
    ],
  },
]

export function PublicFooter() {
  const { pathname } = useLocation()

  return (
    <footer className={styles.footer}>
      <Container>
        <div className={styles.rule} />
        <div className={styles.grid}>
          <div className={styles.brand}>
            <Link
              to={publicRoutes.home}
              className={styles.cartouche}
              aria-label="CAMPUS CONNECT — accueil"
            >
              <img src={logo} alt="" width={336} height={116} />
            </Link>
            <p className={styles.tagline}>Connecter. Apprendre. Réussir.</p>
            <p className={styles.description}>
              Une plateforme de services numériques pour la communauté universitaire.
            </p>
          </div>
          {COLUMNS.map((column) => (
            <nav key={column.title} className={styles.column} aria-label={column.title}>
              <h2 className={styles.columnTitle}>{column.title}</h2>
              <ul>
                {column.links.map((link) => (
                  <li key={link.label}>
                    <Link
                      to={link.to}
                      onClick={(e) => {
                        // « Accueil » sur l'accueil : retour en haut de page (SCROLL_TO hero).
                        if (link.to === publicRoutes.home && pathname === publicRoutes.home) {
                          window.scrollTo({ top: 0, behavior: 'smooth' })
                          return
                        }
                        // « Fonctionnalités », « Établissements », « Aide » vers une section de la page courante.
                        const section =
                          link.to === publicRoutes.features
                            ? inPageTarget(pathname, 'footerFeatures')
                            : link.to === publicRoutes.institutions
                              ? inPageTarget(pathname, 'institutions')
                              : link.to === publicRoutes.help
                                ? inPageTarget(pathname, 'help')
                                : undefined
                        if (section) {
                          e.preventDefault()
                          scrollToSection(section)
                        }
                      }}
                    >
                      {link.label}
                    </Link>
                  </li>
                ))}
              </ul>
            </nav>
          ))}
        </div>
        <div className={`${styles.rule} ${styles.finalRule}`} />
        <p className={styles.legal}>CAMPUS CONNECT · Côte d’Ivoire</p>
      </Container>
    </footer>
  )
}
