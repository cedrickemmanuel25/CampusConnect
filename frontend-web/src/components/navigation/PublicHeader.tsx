import { useRef, useState } from 'react'
import { Link, useLocation } from 'react-router'
import logo from '@/assets/brand/logo-horizontal.svg'
import { ButtonLink, Button } from '@/components/ui/Button'
import { inPageTarget, scrollToSection } from './inPageSections'
import { PublicMenu } from './PublicMenu'
import { publicRoutes } from './publicRoutes'
import styles from './PublicHeader.module.css'

/**
 * En-tête public (PUB-01 à PUB-06), fixe en haut de page.
 * Desktop : navigation complète. Tablette et Mobile Web : « Connexion » + bouton « Menu »
 * qui ouvre le menu repliable (PUB-0x / Menu).
 */
export function PublicHeader() {
  const [menuOpen, setMenuOpen] = useState(false)
  const menuButton = useRef<HTMLButtonElement>(null)
  const { pathname } = useLocation()
  const featuresSection = inPageTarget(pathname, 'headerFeatures')
  const institutionsSection = inPageTarget(pathname, 'institutions')
  const helpSection = inPageTarget(pathname, 'help')
  // Page courante : soulignement Brand/Cobalt (maquette PUB-02 fournie par le porteur, KNOWN_ISSUES E14).
  const current = (route: string) =>
    pathname === route ? { 'aria-current': 'page' as const, className: styles.current } : {}

  return (
    <header className={styles.header}>
      <div className={styles.inner}>
        <Link to={publicRoutes.home} className={styles.logo} aria-label="CAMPUS CONNECT — accueil">
          <img src={logo} alt="" width={336} height={116} />
        </Link>

        <nav className={styles.nav} aria-label="Navigation principale">
          <ButtonLink
            variant="ghost"
            {...current(publicRoutes.features)}
            to={featuresSection ? `#${featuresSection}` : publicRoutes.features}
            onClick={(e) => {
              if (!featuresSection) return
              e.preventDefault()
              scrollToSection(featuresSection)
            }}
          >
            Fonctionnalités
          </ButtonLink>
          <ButtonLink
            variant="ghost"
            {...current(publicRoutes.institutions)}
            to={institutionsSection ? `#${institutionsSection}` : publicRoutes.institutions}
            onClick={(e) => {
              if (!institutionsSection) return
              e.preventDefault()
              scrollToSection(institutionsSection)
            }}
          >
            Établissements
          </ButtonLink>
          <ButtonLink variant="ghost" {...current(publicRoutes.about)} to={publicRoutes.about}>
            À propos
          </ButtonLink>
          <ButtonLink
            variant="ghost"
            {...current(publicRoutes.help)}
            to={helpSection ? `#${helpSection}` : publicRoutes.help}
            onClick={(e) => {
              if (!helpSection) return
              e.preventDefault()
              scrollToSection(helpSection)
            }}
          >
            Aide
          </ButtonLink>
        </nav>

        <div className={styles.actions}>
          <ButtonLink variant="secondary" to={publicRoutes.login} className={styles.login}>
            Connexion
          </ButtonLink>
          <ButtonLink variant="primary" to={publicRoutes.join} className={styles.join}>
            Rejoindre mon établissement
          </ButtonLink>
          <Button
            ref={menuButton}
            variant="secondary"
            size={44}
            className={styles.menuButton}
            aria-haspopup="dialog"
            aria-expanded={menuOpen}
            onClick={() => setMenuOpen(true)}
          >
            Menu
          </Button>
        </div>
      </div>
      <PublicMenu
        open={menuOpen}
        onClose={() => {
          setMenuOpen(false)
          menuButton.current?.focus()
        }}
      />
    </header>
  )
}
