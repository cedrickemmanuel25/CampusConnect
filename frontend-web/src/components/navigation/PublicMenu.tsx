import { useEffect, useRef } from 'react'
import { useLocation } from 'react-router'
import { Button, ButtonLink } from '@/components/ui/Button'
import { publicRoutes } from './publicRoutes'
import styles from './PublicMenu.module.css'

type Props = { open: boolean; onClose: () => void }

/**
 * Menu repliable du site public (Tablette et Mobile Web) — « PUB-01 / Menu / tablette | mobile-web ».
 * Superposition centrée, sans voile (overlayBackground NONE), apparition en fondu 180 ms.
 * « À propos » mène à la page `/a-propos` (KNOWN_ISSUES E13) au lieu du panneau « PUB-01 / Transition / about ».
 * <dialog> natif : focus piégé, Échap pour fermer, focus rendu au bouton « Menu ».
 */
export function PublicMenu({ open, onClose }: Props) {
  const dialog = useRef<HTMLDialogElement>(null)
  const location = useLocation()

  useEffect(() => {
    const d = dialog.current
    if (!d) return
    if (open && !d.open) {
      d.showModal()
    } else if (!open && d.open) {
      d.close()
    }
  }, [open])

  // Une navigation depuis le menu le referme.
  useEffect(() => {
    if (dialog.current?.open) onClose()
    // eslint-disable-next-line react-hooks/exhaustive-deps -- uniquement au changement d'adresse
  }, [location.pathname, location.hash])

  return (
    <dialog
      ref={dialog}
      className={styles.dialog}
      aria-labelledby="public-menu-title"
      onCancel={(e) => {
        e.preventDefault()
        onClose()
      }}
    >
      <div className={styles.panel}>
        <h2 id="public-menu-title" className={styles.title}>
          Navigation
        </h2>
        <nav className={styles.list} aria-label="Navigation principale">
          <ButtonLink variant="secondary" size={42} block to={publicRoutes.features}>
            Fonctionnalités
          </ButtonLink>
          <ButtonLink variant="secondary" size={42} block to={publicRoutes.institutions}>
            Établissements
          </ButtonLink>
          <ButtonLink variant="secondary" size={42} block to={publicRoutes.about}>
            À propos
          </ButtonLink>
          <ButtonLink variant="secondary" size={42} block to={publicRoutes.help}>
            Aide
          </ButtonLink>
          <ButtonLink variant="secondary" size={42} block to={publicRoutes.login}>
            Connexion
          </ButtonLink>
          <ButtonLink variant="primary" size={42} block to={publicRoutes.join}>
            Rejoindre mon établissement
          </ButtonLink>
          <Button variant="secondary" size={42} block onClick={onClose}>
            Fermer le menu
          </Button>
        </nav>
      </div>
    </dialog>
  )
}
