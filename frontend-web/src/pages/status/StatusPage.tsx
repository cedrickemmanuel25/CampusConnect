import type { ReactNode } from 'react'
import logo from '@/assets/brand/logo-horizontal.svg'
import styles from './StatusPage.module.css'

/**
 * Page d'état plein écran commune à ACC-14 (accès indisponible) et ACC-15 (maintenance, réseau,
 * reprise), Web. Logo, pictogramme, repère, titre, signature Solar, description, encadré, actions
 * et pied de page « CAMPUS CONNECT · … / Connecter. Apprendre. Réussir. ».
 */
export function StatusPage({
  variant,
  picto,
  marker,
  title,
  description,
  markerTone = 'brand',
  progress,
  box,
  actions,
  footer,
}: {
  variant: 'access' | 'service'
  picto: string
  marker: string
  title: string
  description: ReactNode
  /** Repère vert « REPRISE CONFIRMÉE » (ACC-15 restored). */
  markerTone?: 'brand' | 'success'
  /** Indicateur sous la description (ACC-15 checking). */
  progress?: ReactNode
  box?: ReactNode
  actions: ReactNode
  footer: string
}) {
  const size = variant === 'access' ? 96 : 82
  return (
    <div className={`${styles.page} ${variant === 'service' ? styles.service : ''}`}>
      <img className={styles.logo} src={logo} alt="CAMPUS CONNECT" width={200} height={69} />
      <main className={styles.main}>
        <img className={styles.picto} src={picto} alt="" width={size} height={size} />
        <div className={styles.text}>
          <p className={`${styles.marker} ${markerTone === 'success' ? styles.markerSuccess : ''}`}>
            {marker}
          </p>
          <h1 className={styles.title}>{title}</h1>
          <span className={styles.bar} aria-hidden="true" />
          <p className={styles.description}>{description}</p>
          {progress}
        </div>
        {box ? <div className={styles.box}>{box}</div> : null}
        <div className={styles.actions}>{actions}</div>
      </main>
      <footer className={styles.footer}>
        <p>{footer}</p>
        <p>Connecter. Apprendre. Réussir.</p>
      </footer>
    </div>
  )
}
