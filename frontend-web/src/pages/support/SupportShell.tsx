import { useEffect, useId, useRef, type ReactNode } from 'react'
import { Link } from 'react-router'
import logo from '@/assets/brand/logo-horizontal.svg'
import backIcon from '@/assets/support/retour.svg'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { ticketStatus, type TicketStatus } from '@/services/api/support'
import s from './support.module.css'

/**
 * Coquille « Assistance » d'ACC-12, Web (maquettes 54624:13317 et suivantes) : logo officiel, rubrique,
 * « Retour au centre d'aide » (ACC-11), filet ; pied « CAMPUS CONNECT · Assistance ».
 * ACC-11 (7796:10697…) reprend la même coquille avec son lien (« Retour à mon compte » ou
 * « Se connecter », 294 px) et son pied « CAMPUS CONNECT · Centre d'aide ».
 */
export function SupportShell({
  children,
  link = { to: accountRoutes.help, label: 'Retour au centre d’aide' },
  footer = 'CAMPUS CONNECT · Assistance',
  mainClassName,
}: {
  children: ReactNode
  /** Lien de l'en-tête ; `null` : aucun (mode encore inconnu). */
  link?: { to: string; label: string; onClick?: () => void; narrow?: boolean } | null
  footer?: string
  mainClassName?: string
}) {
  return (
    <div className={s.page}>
      <header className={s.topbar}>
        <Link to={publicRoutes.home} className={s.logo} aria-label="CAMPUS CONNECT — accueil">
          <img src={logo} alt="" width={155} height={53} />
        </Link>
        <span className={s.topSep} aria-hidden="true" />
        <span className={s.section}>Assistance</span>
        {link ? (
          <Link
            to={link.to}
            className={`${s.helpLink} ${link.narrow ? s.helpLinkNarrow : ''}`}
            onClick={link.onClick}
          >
            {link.label}
          </Link>
        ) : null}
      </header>
      <main className={mainClassName ?? s.main}>{children}</main>
      <footer className={s.footer}>
        <span>{footer}</span>
        <span>Ne partagez jamais votre mot de passe.</span>
      </footer>
    </div>
  )
}

/** Lien « ← Mes tickets » (220 × 44, y 105). */
export function BackToTickets({ onClick, to }: { onClick?: () => void; to: string }) {
  return (
    <Link
      to={to}
      className={s.back}
      onClick={(event) => {
        if (onClick) {
          event.preventDefault()
          onClick()
        }
      }}
    >
      <img src={backIcon} alt="" width={20} height={20} />
      <span>Mes tickets</span>
    </Link>
  )
}

/** Pastille de statut (Ouvert, En cours, Clôturé). */
export function StatusBadge({ status, wide }: { status: TicketStatus; wide?: boolean }) {
  const { label, tone } = ticketStatus(status)
  return (
    <span className={`${s.badge} ${s[`badge_${tone}`]} ${wide ? s.badgeWide : ''}`}>{label}</span>
  )
}

/**
 * Panneau 560 px d'ACC-12 (titre Sora 20, texte, actions empilées 512 px). Échap ferme ; focus piégé
 * et rendu à l'élément d'origine.
 */
export function SupportDialog({
  title,
  text,
  onClose,
  children,
}: {
  title: string
  text?: string
  onClose: () => void
  children: ReactNode
}) {
  const titleId = useId()
  const textId = useId()
  const ref = useRef<HTMLDivElement>(null)
  const close = useRef(onClose)
  useEffect(() => {
    close.current = onClose
  }, [onClose])

  useEffect(() => {
    const opener = document.activeElement as HTMLElement | null
    const root = ref.current
    root?.querySelector<HTMLElement>('button')?.focus()
    function onKey(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        event.preventDefault()
        close.current()
        return
      }
      if (event.key !== 'Tab' || !root) return
      const items = [...root.querySelectorAll<HTMLElement>('button, [href]')].filter(
        (el) => !el.hasAttribute('disabled'),
      )
      if (items.length === 0) return
      const first = items[0]
      const last = items[items.length - 1]
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
      }
    }
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('keydown', onKey)
      opener?.focus?.()
    }
  }, [])

  return (
    <div className={s.scrim}>
      <div
        ref={ref}
        className={s.dialog}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={text ? textId : undefined}
      >
        <h2 id={titleId}>{title}</h2>
        {text ? <p id={textId}>{text}</p> : null}
        <div className={s.dialogActions}>{children}</div>
      </div>
    </div>
  )
}
