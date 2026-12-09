import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react'
import { Link, useBlocker, useNavigate } from 'react-router'
import alertIcon from '@/assets/support/alerte.svg'
import sentIcon from '@/assets/support/demande-envoyee.svg'
import clipIcon from '@/assets/support/trombone.svg'
import tileIcon from '@/assets/support/tuile-message.svg'
import { accountRoutes, ticketRoute } from '@/components/navigation/accountRoutes'
import { authRoutes } from '@/components/navigation/authRoutes'
import { me, type AuthContext } from '@/services/api/auth'
import { uploadEvidence } from '@/services/api/membership'
import {
  ATTACHMENT_ACCEPT,
  ATTACHMENT_MAX_BYTES,
  TICKET_CATEGORIES,
  attachmentRefusal,
  categoryLabel,
  createTicket,
  type TicketCategory,
} from '@/services/api/support'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import { BackToTickets, SupportDialog, SupportShell } from './SupportShell'
import s from './support.module.css'

/** Établissement (ou plateforme) de l'espace actif : « Établissement — Rôle » côté serveur. */
function contextName(context: AuthContext | null): string {
  return context?.label.split(' — ')[0] || 'CAMPUS CONNECT'
}

/**
 * ACC-12 Nouvelle demande, Web (maquettes new 54624:16283, validation 16349, attached 16485, fileError
 * 16551, sendError 16621, success 16723). Le contexte est l'espace actif ; aucun mot de passe demandé.
 */
export function NewTicketPage() {
  const navigate = useNavigate()
  const [context, setContext] = useState<AuthContext | null>(null)
  const [category, setCategory] = useState<TicketCategory | null>(null)
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [file, setFile] = useState<{ id: number; name: string } | null>(null)
  const [uploading, setUploading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [invalid, setInvalid] = useState(false)
  const [sendFailed, setSendFailed] = useState(false)
  const [sending, setSending] = useState(false)
  const [picker, setPicker] = useState(false)
  const [discard, setDiscard] = useState(false)
  const [created, setCreated] = useState<{ id: number; reference: string } | null>(null)
  const key = useRef(`acc12-${crypto.randomUUID()}`)
  const input = useRef<HTMLInputElement>(null)
  const leaving = useRef(false)

  const dirty =
    created === null && (category !== null || subject !== '' || body !== '' || file !== null)
  const blocker = useBlocker(
    ({ currentLocation, nextLocation }) =>
      !leaving.current && dirty && currentLocation.pathname !== nextLocation.pathname,
  )

  const sessionLost = useCallback(() => {
    setReturnTo(accountRoutes.newTicket)
    navigate(authRoutes.login, { replace: true })
  }, [navigate])

  useEffect(() => {
    document.title = 'Nouvelle demande · Mes tickets · CAMPUS CONNECT'
    let alive = true
    me()
      .then((r) => alive && setContext(r.context))
      .catch((err: unknown) => {
        if (alive && toApiError(err).kind === 'unauthenticated') sessionLost()
      })
    return () => {
      alive = false
    }
  }, [sessionLost])

  async function attach(selected: File | undefined) {
    if (!selected) return
    setError(null)
    if (selected.size > ATTACHMENT_MAX_BYTES) {
      setError(attachmentRefusal('size'))
      return
    }
    setUploading(true)
    try {
      const uploaded = await uploadEvidence(selected)
      setFile({ id: uploaded.file_id, name: uploaded.original_name })
    } catch (err) {
      const apiError = toApiError(err)
      if (apiError.kind === 'unauthenticated') sessionLost()
      else setError(attachmentRefusal(apiError))
    } finally {
      setUploading(false)
      if (input.current) input.current.value = ''
    }
  }

  async function submit(event: FormEvent) {
    event.preventDefault()
    if (!category || !subject.trim() || !body.trim()) {
      setInvalid(true)
      setSendFailed(false)
      setError('Renseignez les champs obligatoires.')
      return
    }
    setSending(true)
    setError(null)
    setInvalid(false)
    try {
      const result = await createTicket({
        institutionId: context?.institution_id ?? null,
        category,
        subject: subject.trim(),
        body: body.trim(),
        fileId: file?.id,
        idempotencyKey: key.current,
      })
      setSendFailed(false)
      setCreated({ id: result.ticket_id, reference: result.reference })
    } catch (err) {
      const apiError = toApiError(err)
      if (apiError.kind === 'unauthenticated') sessionLost()
      else if (apiError.code === 'INVALID_FILE') {
        setFile(null)
        setError('La pièce jointe n’est plus disponible. Ajoutez-la de nouveau.')
      } else {
        setSendFailed(true)
        setError('Échec d’envoi. Votre texte est conservé.')
      }
    } finally {
      setSending(false)
    }
  }

  if (created) {
    return (
      <SupportShell>
        <BackToTickets to={accountRoutes.tickets} />
        <div className={s.success}>
          <img src={sentIcon} alt="" width={64} height={64} />
          <h1>Votre demande a été envoyée</h1>
          <p className={s.successRef}>Référence : {created.reference}</p>
          <p className={s.successText}>Votre ticket est disponible dans Mes tickets.</p>
          <Link className={s.primary} to={ticketRoute(created.id)}>
            Consulter mon ticket
          </Link>
          <Link className={s.secondary} to={accountRoutes.tickets}>
            Retour à mes tickets
          </Link>
        </div>
      </SupportShell>
    )
  }

  const leave = () => (dirty ? setDiscard(true) : navigate(accountRoutes.tickets))

  return (
    <SupportShell>
      <BackToTickets to={accountRoutes.tickets} onClick={leave} />
      <div className={s.formHead}>
        <div>
          <h1 className={s.title}>Nouvelle demande</h1>
          <span className={s.mark} aria-hidden="true" />
          <p className={s.lead}>Décrivez votre difficulté pour obtenir de l’aide.</p>
        </div>
      </div>

      <div className={s.form}>
        <form noValidate onSubmit={submit}>
          <p className={s.context}>Contexte · {contextName(context)}</p>

          <div className={s.group}>
            <span className={s.label} id="ticket-category">
              Catégorie *
            </span>
            <button
              type="button"
              className={s.select}
              aria-labelledby="ticket-category"
              aria-describedby="ticket-category-value"
              aria-invalid={invalid && !category ? true : undefined}
              data-value={category ?? undefined}
              onClick={() => setPicker(true)}
            >
              <span id="ticket-category-value">
                {category ? categoryLabel(category) : 'Sélectionner une catégorie'}
              </span>
            </button>
          </div>

          <div className={s.group}>
            <label className={s.label} htmlFor="ticket-subject">
              Objet *
            </label>
            <input
              id="ticket-subject"
              className={s.field}
              placeholder="Saisissez un objet"
              value={subject}
              maxLength={191}
              aria-invalid={invalid && !subject.trim() ? true : undefined}
              onChange={(e) => setSubject(e.target.value)}
            />
          </div>

          <div className={s.group}>
            <label className={s.label} htmlFor="ticket-body">
              Description *
            </label>
            <textarea
              id="ticket-body"
              className={s.textarea}
              placeholder="Décrivez le problème rencontré…"
              value={body}
              maxLength={10000}
              aria-invalid={invalid && !body.trim() ? true : undefined}
              onChange={(e) => setBody(e.target.value)}
            />
          </div>

          <div className={s.attachGroup}>
            <span className={s.label} id="ticket-file">
              Pièce jointe (facultative)
            </span>
            <input
              ref={input}
              className={s.fileInput}
              type="file"
              accept={ATTACHMENT_ACCEPT}
              tabIndex={-1}
              aria-hidden="true"
              onChange={(e) => void attach(e.target.files?.[0])}
            />
            {file ? (
              <div className={s.attach} aria-labelledby="ticket-file">
                <img src={clipIcon} alt="" width={20} height={20} />
                <span>{file.name} · </span>
                <button
                  type="button"
                  className={s.link}
                  onClick={() => setFile(null)}
                  aria-label={`Retirer ${file.name}`}
                >
                  Retirer
                </button>
              </div>
            ) : (
              <button
                type="button"
                className={s.attach}
                aria-labelledby="ticket-file ticket-file-action"
                onClick={() => input.current?.click()}
                disabled={uploading}
                aria-busy={uploading || undefined}
              >
                <img src={clipIcon} alt="" width={20} height={20} />
                <span id="ticket-file-action">
                  {uploading ? 'Téléversement…' : 'Ajouter un fichier autorisé'}
                </span>
              </button>
            )}
          </div>

          <div className={s.errorSlot}>
            {error ? (
              <p className={s.error} role="alert">
                <img src={alertIcon} alt="" width={20} height={20} />
                {error}
              </p>
            ) : null}
          </div>

          <p className={s.privacy}>Ne communiquez jamais votre mot de passe.</p>
          <div className={s.formActions}>
            <button
              type="submit"
              className={s.primary}
              disabled={sending || uploading}
              aria-busy={sending || undefined}
            >
              {sendFailed ? 'Réessayer' : 'Envoyer la demande'}
            </button>
            <button type="button" className={s.plain} onClick={leave}>
              Annuler
            </button>
          </div>
        </form>

        <aside className={s.tips}>
          <img src={tileIcon} alt="" width={44} height={44} />
          <h2>Pour une réponse utile</h2>
          <p>
            Indiquez ce que vous essayiez de faire, le problème observé et, si nécessaire, une
            capture nettoyée.
          </p>
          <p>N’envoyez aucune donnée confidentielle.</p>
        </aside>
      </div>

      {picker ? (
        <SupportDialog title="Choisir une catégorie" onClose={() => setPicker(false)}>
          {TICKET_CATEGORIES.map((c) => (
            <button
              key={c.id}
              type="button"
              className={s.choice}
              aria-pressed={category === c.id}
              onClick={() => {
                setCategory(c.id)
                setPicker(false)
                if (error === 'Renseignez les champs obligatoires.') setError(null)
              }}
            >
              {c.label}
            </button>
          ))}
          <button type="button" className={s.plain} onClick={() => setPicker(false)}>
            Annuler
          </button>
        </SupportDialog>
      ) : null}

      {discard || blocker.state === 'blocked' ? (
        <SupportDialog
          title="Abandonner la demande ?"
          text="Les modifications non envoyées seront perdues."
          onClose={() => (discard ? setDiscard(false) : blocker.reset?.())}
        >
          <button
            type="button"
            className={s.danger}
            onClick={() => {
              if (blocker.state === 'blocked') blocker.proceed()
              else {
                leaving.current = true
                navigate(accountRoutes.tickets)
              }
            }}
          >
            Abandonner
          </button>
          <button
            type="button"
            className={s.plain}
            onClick={() => (discard ? setDiscard(false) : blocker.reset?.())}
          >
            Continuer la saisie
          </button>
        </SupportDialog>
      ) : null}
    </SupportShell>
  )
}
