import { useEffect, useId, useRef, type ReactNode } from 'react'
import { Icon, type IconName } from '@/components/ui/Icon'
import { initials, type Profile } from '@/services/api/account'
import s from './account.module.css'

/** Avatar facultatif : photo du compte, à défaut les initiales (Sora 700, ~29 % du diamètre). */
export function Avatar({ profile, size }: { profile: Profile; size: number }) {
  return (
    <span
      className={s.avatar}
      style={{ width: size, height: size, fontSize: size * 0.29, lineHeight: 1.26 }}
      aria-hidden="true"
    >
      {profile.avatar?.url ? <img src={profile.avatar.url} alt="" /> : initials(profile)}
    </span>
  )
}

export function Banner({ tone, children }: { tone: 'success' | 'danger'; children: ReactNode }) {
  return (
    <div
      className={`${s.banner} ${tone === 'success' ? s.bannerSuccess : s.bannerDanger}`}
      role={tone === 'success' ? 'status' : 'alert'}
    >
      <Icon name={tone === 'success' ? 'check' : 'help'} size={22} />
      <span>{children}</span>
    </div>
  )
}

/**
 * Dialogue modal 560 px (maquettes « abandon », « deconnexion », « avatar ») : voile Text/Primary 50 %,
 * titre Sora 19, bouton ×. Échap et le bouton × ferment ; le focus est rendu à l'élément d'origine.
 */
export function Dialog({
  title,
  onClose,
  children,
  initialFocus,
}: {
  title: string
  onClose: () => void
  children: ReactNode
  /** Sélecteur de l'élément à focaliser à l'ouverture (premier bouton du pied par défaut). */
  initialFocus?: string
}) {
  const titleId = useId()
  const ref = useRef<HTMLDivElement>(null)
  const close = useRef(onClose)
  useEffect(() => {
    close.current = onClose
  }, [onClose])

  useEffect(() => {
    const opener = document.activeElement as HTMLElement | null
    const root = ref.current
    const target =
      (initialFocus ? root?.querySelector<HTMLElement>(initialFocus) : null) ??
      root?.querySelector<HTMLElement>('[data-autofocus]') ??
      root?.querySelector<HTMLElement>('button')
    target?.focus()

    function onKey(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        event.preventDefault()
        close.current()
        return
      }
      if (event.key !== 'Tab' || !root) return
      const items = [...root.querySelectorAll<HTMLElement>('button, input, [href]')].filter(
        (el) => !el.hasAttribute('disabled') && el.tabIndex !== -1,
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
  }, [initialFocus])

  return (
    <div className={s.scrim}>
      <div ref={ref} className={s.dialog} role="dialog" aria-modal="true" aria-labelledby={titleId}>
        <div className={s.dialogHead}>
          <h2 id={titleId}>{title}</h2>
          <button type="button" className={s.close} onClick={onClose} aria-label="Fermer">
            ×
          </button>
        </div>
        {children}
      </div>
    </div>
  )
}

/** Corps standard : icône, question, deux lignes, puis les deux actions. */
export function ConfirmBody({
  icon,
  question,
  lines,
  cancelLabel,
  onCancel,
  confirmLabel,
  onConfirm,
  confirmTone = 'primary',
  busy = false,
}: {
  icon: IconName
  question: string
  lines: string[]
  cancelLabel: string
  onCancel: () => void
  confirmLabel: string
  onConfirm: () => void
  confirmTone?: 'primary' | 'danger'
  busy?: boolean
}) {
  return (
    <>
      <div className={s.dialogBody}>
        <Icon name={icon} size={22} />
        <div>
          <h3>{question}</h3>
          {lines.map((line) => (
            <p key={line}>{line}</p>
          ))}
        </div>
      </div>
      <div className={s.dialogFoot}>
        <button
          type="button"
          className={`${s.button} ${s.secondary}`}
          onClick={onCancel}
          disabled={busy}
          data-autofocus
        >
          {cancelLabel}
        </button>
        <button
          type="button"
          className={`${s.button} ${confirmTone === 'danger' ? s.dangerSolid : s.primary}`}
          onClick={onConfirm}
          disabled={busy}
          aria-busy={busy || undefined}
        >
          {confirmLabel}
        </button>
      </div>
    </>
  )
}

/** Dialogue « Modifications non enregistrées » (maquettes « abandon » et « prefabandon »). */
export function AbandonDialog({ onStay, onLeave }: { onStay: () => void; onLeave: () => void }) {
  return (
    <Dialog title="Modifications non enregistrées" onClose={onStay}>
      <ConfirmBody
        icon="help"
        question="Quitter sans enregistrer ?"
        lines={[
          'Les modifications apportées seront perdues.',
          'Vous pouvez continuer à modifier vos informations.',
        ]}
        cancelLabel="Continuer"
        onCancel={onStay}
        confirmLabel="Abandonner"
        onConfirm={onLeave}
      />
    </Dialog>
  )
}
