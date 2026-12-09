import type { ComponentPropsWithRef, ReactNode } from 'react'
import { Link } from 'react-router'
import logo from '@/assets/brand/logo-horizontal.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import styles from './JoinShell.module.css'

const JOIN_STEPS = [
  'Identité et contact',
  'Établissement et matricule',
  'Justificatif',
  'Récapitulatif',
] as const

/**
 * Zone de contenu des écrans ACC-07 et ACC-08 Web (Figma 86:7402, 99:8820) : en-tête blanc de 108 px
 * (logo officiel, « Quitter »), colonne de 480 px, progression en 4 segments, titre Sora 31 px.
 * `pinned` : actions calées en bas d'écran (ACC-07, bouton à 754 px sur 900) ; `flow` : actions à la
 * suite du contenu (ACC-08).
 */
export function JoinShell({
  step,
  marker,
  title,
  titleId = 'rattachement-titre',
  intro,
  children,
  actions,
  layout = 'pinned',
}: {
  /** Étape 1 à 4 du parcours ; absente sur ACC-08. */
  step?: 1 | 2 | 3 | 4
  marker?: string
  title: string
  titleId?: string
  intro?: ReactNode
  children?: ReactNode
  actions?: ReactNode
  layout?: 'pinned' | 'flow'
}) {
  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <Link to={publicRoutes.home} className={styles.logo} aria-label="CAMPUS CONNECT — accueil">
          <img src={logo} alt="" width={336} height={116} />
        </Link>
        <Link to={authRoutes.login} className={styles.quit}>
          Quitter
        </Link>
      </header>
      <section
        className={[styles.column, layout === 'flow' && styles.flow, marker && styles.withMarker]
          .filter(Boolean)
          .join(' ')}
        aria-labelledby={titleId}
      >
        {step ? (
          <div className={styles.progress}>
            <p className={styles.progressText}>
              <span className={styles.progressStep}>Étape {step} sur 4</span>
              <span>{JOIN_STEPS[step - 1]}</span>
            </p>
            <ol className={styles.bars} aria-hidden="true">
              {JOIN_STEPS.map((label, index) => (
                <li key={label} className={index < step ? styles.barDone : styles.bar} />
              ))}
            </ol>
          </div>
        ) : null}
        {marker ? (
          <p className={styles.marker}>
            <span className={styles.markerBar} aria-hidden="true" />
            {marker}
          </p>
        ) : null}
        <h1 id={titleId} className={marker ? styles.titleFlow : styles.title}>
          {title}
        </h1>
        {intro ? <p className={styles.intro}>{intro}</p> : null}
        <div className={styles.body}>{children}</div>
        {actions ? <div className={styles.actions}>{actions}</div> : null}
      </section>
    </div>
  )
}

/** Champ « Access / ACC-07 / Champ Web » : libellé 13 px gras, surface blanche 52 px, rayon 12. */
export function JoinField({
  id,
  label,
  message,
  messageTone = 'danger',
  ...input
}: Omit<ComponentPropsWithRef<'input'>, 'className'> & {
  id: string
  label: string
  message?: string
  messageTone?: 'danger' | 'warning'
}) {
  return (
    <div className={styles.field}>
      <label htmlFor={id} className={styles.label}>
        {label}
      </label>
      <input
        id={id}
        className={styles.input}
        aria-describedby={message ? `${id}-message` : undefined}
        {...input}
      />
      {message ? (
        <p
          id={`${id}-message`}
          className={messageTone === 'danger' ? styles.message : styles.messageWarning}
          role={messageTone === 'danger' ? 'alert' : 'status'}
        >
          {message}
        </p>
      ) : null}
    </div>
  )
}

/** Bloc d'état centré : visuel 96 px, message 18 ou 20 px gras, description 14 px. */
export function JoinStatus({
  visual,
  width = 96,
  height = 96,
  heading,
  large = false,
  children,
}: {
  visual: string
  width?: number
  height?: number
  heading: string
  large?: boolean
  children?: ReactNode
}) {
  return (
    <div className={styles.status}>
      <img src={visual} alt="" width={width} height={height} className={styles.statusVisual} />
      <p className={large ? styles.statusHeadingLarge : styles.statusHeading}>{heading}</p>
      {children ? <p className={styles.statusText}>{children}</p> : null}
    </div>
  )
}
