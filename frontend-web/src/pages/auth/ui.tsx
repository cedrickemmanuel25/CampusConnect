import { useId, useState, type ComponentPropsWithRef, type ReactNode } from 'react'
import { Link } from 'react-router'
import logo from '@/assets/brand/logo-horizontal.svg'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import styles from './ui.module.css'

/**
 * Éléments communs des écrans d'accès Web (composants Figma « Auth / Web / … », page 00) :
 * carte de 440 px, logo officiel, retour, repère solaire, champs, messages, bouton principal 288 × 54,
 * blocs d'état centrés. Toutes les valeurs viennent des maquettes ACC-02 → ACC-05 (1440 × 900).
 */

export function AuthCard({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <div className={styles.stage}>
      <section className={[styles.card, className].filter(Boolean).join(' ')}>{children}</section>
    </div>
  )
}

export function CardLogo({ compact = false }: { compact?: boolean }) {
  return (
    <Link
      to={publicRoutes.home}
      className={compact ? styles.logoCompact : styles.logo}
      aria-label="CAMPUS CONNECT — accueil"
    >
      <img src={logo} alt="" width={336} height={116} />
    </Link>
  )
}

export function BackLink({
  to,
  children,
  onClick,
}: {
  to?: string
  children: ReactNode
  onClick?: () => void
}) {
  const content = (
    <>
      <span aria-hidden="true">‹</span>
      {children}
    </>
  )
  if (onClick)
    return (
      <button type="button" className={styles.back} onClick={onClick}>
        {content}
      </button>
    )
  return (
    <Link to={to ?? publicRoutes.login} className={styles.back}>
      {content}
    </Link>
  )
}

/** Repère : trait Brand/Solar 25 × 3 + libellé en capitales (« ACCÈS SÉCURISÉ »…). */
export function Marker({ children }: { children?: ReactNode }) {
  return (
    <p className={styles.marker}>
      <span className={styles.markerBar} aria-hidden="true" />
      {children}
    </p>
  )
}

export function Title({
  id,
  children,
  size = 'card',
}: {
  id?: string
  children: ReactNode
  size?: 'card' | 'login'
}) {
  return (
    <h1 id={id} className={size === 'login' ? styles.titleLogin : styles.title}>
      {children}
    </h1>
  )
}

export function Intro({ children }: { children: ReactNode }) {
  return <p className={styles.intro}>{children}</p>
}

type FieldProps = Omit<ComponentPropsWithRef<'input'>, 'id' | 'className'> & {
  label: string
  /** Texte d'aide ou de retour sous le champ. */
  hint?: ReactNode
  hintTone?: 'neutral' | 'success' | 'danger' | 'warning'
  invalid?: boolean
}

export function TextField({ label, hint, hintTone = 'neutral', invalid, ...input }: FieldProps) {
  const id = useId()
  return (
    <div className={styles.field}>
      <label htmlFor={id} className={styles.label}>
        {label}
      </label>
      <div className={styles.control}>
        <input
          id={id}
          className={styles.input}
          aria-invalid={invalid || undefined}
          aria-describedby={hint ? `${id}-hint` : undefined}
          {...input}
        />
      </div>
      {hint ? (
        <p id={`${id}-hint`} className={[styles.hint, styles[`hint-${hintTone}`]].join(' ')}>
          {hint}
        </p>
      ) : null}
    </div>
  )
}

/** Champ masquable (icône « Œil » 19 px, cible 48 × 54). L'œil passe à 45 % d'opacité quand le texte est visible. */
export function PasswordField(props: Omit<FieldProps, 'type'>) {
  const { label, hint, hintTone = 'neutral', invalid, ...input } = props
  const id = useId()
  const [visible, setVisible] = useState(false)
  return (
    <div className={styles.field}>
      <label htmlFor={id} className={styles.label}>
        {label}
      </label>
      <div className={styles.control}>
        <input
          id={id}
          type={visible ? 'text' : 'password'}
          className={[styles.input, styles.inputWithAction].join(' ')}
          aria-invalid={invalid || undefined}
          aria-describedby={hint ? `${id}-hint` : undefined}
          {...input}
        />
        <button
          type="button"
          className={[styles.eye, visible && styles.eyeOn].filter(Boolean).join(' ')}
          aria-pressed={visible}
          aria-label={visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
          onClick={() => setVisible((v) => !v)}
        >
          <EyeIcon />
        </button>
      </div>
      {hint ? (
        <p id={`${id}-hint`} className={[styles.hint, styles[`hint-${hintTone}`]].join(' ')}>
          {hint}
        </p>
      ) : null}
    </div>
  )
}

/** Message de retour de formulaire (« Retour / invalid », « Retour / limited »…) : 36 px, rayon 8. */
export function Notice({ tone, children }: { tone: 'danger' | 'warning'; children: ReactNode }) {
  return (
    <p
      className={[styles.notice, styles[`notice-${tone}`]].join(' ')}
      role={tone === 'danger' ? 'alert' : 'status'}
    >
      {children}
    </p>
  )
}

/** Bouton principal « Auth / Web / Bouton principal » : 288 × 54, rayon 10. */
export function PrimaryButton({
  children,
  busy,
  className,
  ...rest
}: Omit<ComponentPropsWithRef<'button'>, 'children'> & { children: ReactNode; busy?: boolean }) {
  return (
    <button
      type="submit"
      className={[styles.primary, className].filter(Boolean).join(' ')}
      aria-busy={busy || undefined}
      {...rest}
    >
      {children}
    </button>
  )
}

export function PrimaryLink({ to, children }: { to: string; children: ReactNode }) {
  return (
    <Link to={to} className={styles.primary}>
      {children}
    </Link>
  )
}

/** Lien d'action centré, 13 px gras (Brand/Cobalt) ou discret (Text/Secondary). */
export function TextAction({
  children,
  tone = 'brand',
  className,
  ...rest
}: Omit<ComponentPropsWithRef<'button'>, 'children'> & {
  children: ReactNode
  tone?: 'brand' | 'muted'
}) {
  return (
    <button
      type="button"
      className={[styles.textAction, styles[`text-${tone}`], className].filter(Boolean).join(' ')}
      {...rest}
    >
      {children}
    </button>
  )
}

export function TextLink({
  to,
  children,
  tone = 'brand',
}: {
  to: string
  children: ReactNode
  tone?: 'brand' | 'muted'
}) {
  return (
    <Link to={to} className={[styles.textAction, styles[`text-${tone}`]].join(' ')}>
      {children}
    </Link>
  )
}

/** Bloc d'état centré : pastille 76 px (… / !) ou illustration, repère, titre, description. */
export function StatusBlock({
  visual,
  marker,
  markerTone = 'brand',
  title,
  titleId,
  children,
}: {
  visual?: ReactNode
  marker: string
  markerTone?: 'brand' | 'warning'
  title: string
  titleId?: string
  children?: ReactNode
}) {
  return (
    <div className={styles.status}>
      {visual}
      <p
        className={[styles.statusMarker, markerTone === 'warning' && styles.statusMarkerWarning]
          .filter(Boolean)
          .join(' ')}
      >
        {marker}
      </p>
      <h1 id={titleId} className={styles.statusTitle}>
        {title}
      </h1>
      {children}
    </div>
  )
}

export function StatusBadge({ symbol, tone }: { symbol: '…' | '!'; tone: 'brand' | 'warning' }) {
  return (
    <span
      className={[styles.badge, tone === 'warning' && styles.badgeWarning]
        .filter(Boolean)
        .join(' ')}
      aria-hidden="true"
    >
      {symbol}
    </span>
  )
}

/** Indicateur indéterminé : piste 104 × 4, signal cobalt (+ accent solaire). */
export function ProgressTrack({ label, accent = true }: { label: string; accent?: boolean }) {
  return (
    <span className={styles.track} role="progressbar" aria-label={label}>
      <span className={styles.trackSignal}>
        {accent ? <span className={styles.trackAccent} /> : null}
      </span>
    </span>
  )
}

function EyeIcon() {
  return (
    <svg width="19" height="19" viewBox="0 0 19 19" fill="none" aria-hidden="true">
      <path
        d="M1.58337 9.5C1.58337 9.5 4.75004 4.75 9.50004 4.75C14.25 4.75 17.4167 9.5 17.4167 9.5C17.4167 9.5 14.25 14.25 9.50004 14.25C4.75004 14.25 1.58337 9.5 1.58337 9.5Z"
        stroke="currentColor"
        strokeWidth="1.30625"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
      <path
        d="M11.5583 9.49998C11.5583 10.6368 10.6368 11.5583 9.49998 11.5583C8.3632 11.5583 7.44165 10.6368 7.44165 9.49998C7.44165 8.3632 8.3632 7.44165 9.49998 7.44165C10.6368 7.44165 11.5583 8.3632 11.5583 9.49998Z"
        stroke="currentColor"
        strokeWidth="1.30625"
        strokeLinecap="round"
        strokeLinejoin="round"
      />
    </svg>
  )
}

export function ArrowUpRightIcon() {
  return (
    <svg width="15" height="15" viewBox="0 0 15 15" fill="none" aria-hidden="true">
      <path
        d="M3.75 11.25L11.25 3.75M11.25 11.25V3.75H3.75"
        stroke="currentColor"
        strokeWidth="1.0625"
        strokeLinecap="round"
      />
    </svg>
  )
}

export function InfoIcon() {
  return (
    <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true">
      <path
        d="M12.25 7C12.25 9.89949 9.89949 12.25 7 12.25C4.1005 12.25 1.75 9.89949 1.75 7C1.75 4.1005 4.1005 1.75 7 1.75C9.89949 1.75 12.25 4.1005 12.25 7Z"
        stroke="currentColor"
        strokeWidth="0.875"
      />
      <path d="M7 5.83331V9.33331M7 4.08331V4.66665" stroke="currentColor" strokeWidth="0.875" />
    </svg>
  )
}
