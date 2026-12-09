import { useEffect } from 'react'
import { Outlet, useLocation } from 'react-router'
import { PublicFooter } from '@/components/navigation/PublicFooter'
import { PublicHeader } from '@/components/navigation/PublicHeader'
import styles from './PublicLayout.module.css'

/**
 * Gabarit du site public : en-tête fixe (numberOfFixedChildren = 1), contenu, pied de page.
 * Changement de page : fondu 180 ms (DISSOLVE / EASE_OUT des prototypes PUB).
 * Ancre (#a-propos…) : défilement doux vers la section (SCROLL_TO), sinon retour en haut.
 */
export function PublicLayout() {
  const { pathname, hash } = useLocation()

  useEffect(() => {
    if (hash) {
      const target = document.getElementById(decodeURIComponent(hash.slice(1)))
      if (target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'start' })
        return
      }
    }
    window.scrollTo({ top: 0 })
  }, [pathname, hash])

  return (
    <div className={styles.page}>
      <a className={styles.skip} href="#contenu">
        Aller au contenu
      </a>
      <PublicHeader />
      <main id="contenu" key={pathname} className={styles.main} tabIndex={-1}>
        <Outlet />
      </main>
      <PublicFooter />
    </div>
  )
}
