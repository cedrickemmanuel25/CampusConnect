import { useEffect, useId, useRef, type ReactNode } from 'react'
import { Link } from 'react-router'
import backIcon from '@/assets/notifications/retour.svg'
import s from './notifications.module.css'

/** En-tête d'ACC-13 : retour, « Mon compte / Notifications », titre, signature Solar, chapô. */
export function NotificationsHeader({
  back,
  title,
  lead,
  aside,
}: {
  back: { to: string; label: string }
  title: string
  lead: string
  aside?: ReactNode
}) {
  return (
    <>
      <Link className={s.back} to={back.to}>
        <img src={backIcon} alt="" width={22} height={22} />
        <span>{back.label}</span>
      </Link>
      <p className={s.crumbs}>Mon compte / Notifications</p>
      <div className={s.head}>
        <div>
          <h1 className={s.title}>{title}</h1>
          <span className={s.mark} aria-hidden="true" />
          <p className={s.lead}>{lead}</p>
        </div>
        {aside}
      </div>
    </>
  )
}

/**
 * Overlay 560 px d'ACC-13 (titre Sora 20, texte, actions empilées). Échap ferme ; focus piégé et
 * rendu à l'élément d'origine.
 */
export function NotificationDialog({
  title,
  text,
  onClose,
  children,
}: {
  title: string
  text: string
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
        aria-describedby={textId}
      >
        <h2 id={titleId}>{title}</h2>
        <p id={textId}>{text}</p>
        <div className={s.dialogActions}>{children}</div>
      </div>
    </div>
  )
}
