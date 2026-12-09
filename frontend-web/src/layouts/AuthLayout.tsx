import { Outlet } from 'react-router'
import filigrane from '@/assets/auth/monogramme-filigrane.svg'
import photo from '@/assets/auth/photo-campus-connexion.jpg'
import styles from './AuthLayout.module.css'

/**
 * Gabarit des écrans d'accès Web ACC-02 → ACC-06 (« Architectural Portal », Figma 37:186) :
 * panneau Brand/Cobalt de 790 px à gauche (titre, disque solaire, photo du campus, filigrane du
 * monogramme, signature) et zone de contenu Surface/Porcelain à droite.
 *
 * Les maquettes n'existent qu'en 1440 × 900 (écart E5 / V5) : sous 1024 px, le panneau décoratif est
 * masqué et seul le contenu reste affiché (règle provisoire, docs/setup/KNOWN_ISSUES.md §F).
 */
export function AuthLayout() {
  return (
    <div className={styles.shell}>
      <aside className={styles.portal} aria-hidden="true">
        <img className={styles.filigrane} src={filigrane} alt="" />
        <p className={styles.title}>
          Le savoir
          <br />
          nous relie.
        </p>
        <div className={styles.photoFrame}>
          <span className={styles.disc} />
          <img className={styles.photo} src={photo} alt="" width={1360} height={907} />
        </div>
        <p className={styles.signature}>
          Un seul compte. Des espaces adaptés à votre parcours universitaire.
        </p>
      </aside>
      <main className={styles.main} id="contenu">
        <Outlet />
      </main>
    </div>
  )
}
