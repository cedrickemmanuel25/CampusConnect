import { useCallback, useEffect, useRef, useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import alertIcon from '@/assets/support/alerte.svg'
import agentAvatar from '@/assets/support/avatar-assistance.svg'
import userAvatar from '@/assets/support/avatar-vous.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import { ticketRoute } from '@/components/navigation/accountRoutes'
import {
  categoryLabel,
  closeTicket,
  formatTicketDate,
  getTicket,
  replyToTicket,
  ticketContext,
  ticketsLocation,
  type TicketDetail,
  type TicketFilter,
} from '@/services/api/support'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import { BackToTickets, StatusBadge, SupportDialog, SupportShell } from './SupportShell'
import s from './support.module.css'

type Phase = 'loading' | 'ready' | 'offline' | 'missing'

/**
 * ACC-12 Détail d'un ticket, Web (maquettes detail-0 54624:13406, sent 13611, replyError 13540, detail-2
 * 13744) : fil chronologique des échanges publics, réponse et clôture tant que le ticket est ouvert.
 */
export function TicketPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const { id } = useParams()
  const ticketId = Number(id)
  const filter = (location.state as { filter?: TicketFilter } | null)?.filter ?? 'all'
  const back = ticketsLocation(filter)
  const [ticket, setTicket] = useState<TicketDetail | null>(null)
  const [phase, setPhase] = useState<Phase>('loading')
  const [reply, setReply] = useState('')
  const [sending, setSending] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [confirmClose, setConfirmClose] = useState(false)
  const field = useRef<HTMLTextAreaElement>(null)
  const shown = useRef(false)

  const sessionLost = useCallback(() => {
    setReturnTo(ticketRoute(ticketId))
    navigate(shown.current ? authRoutes.accessUnavailable('expired') : authRoutes.login, {
      replace: true,
    })
  }, [navigate, ticketId])

  const load = useCallback(
    (alive: () => boolean) =>
      getTicket(ticketId)
        .then((detail) => {
          if (!alive()) return
          setTicket(detail)
          setPhase('ready')
          shown.current = true
        })
        .catch((err: unknown) => {
          if (!alive()) return
          const apiError = toApiError(err)
          if (apiError.kind === 'unauthenticated') sessionLost()
          else setPhase(apiError.status === 404 ? 'missing' : 'offline')
        }),
    [ticketId, sessionLost],
  )

  useEffect(() => {
    let alive = true
    void load(() => alive)
    return () => {
      alive = false
    }
  }, [load])

  useEffect(() => {
    document.title = ticket
      ? `${ticket.reference} · Mes tickets · CAMPUS CONNECT`
      : 'Ticket · CAMPUS CONNECT'
  }, [ticket])

  async function send() {
    if (!ticket) return
    const body = reply.trim()
    if (!body) {
      field.current?.focus()
      return
    }
    setSending(true)
    setError(null)
    try {
      await replyToTicket(ticket, body)
      setReply('')
      await load(() => true)
    } catch (err) {
      if (toApiError(err).kind === 'unauthenticated') sessionLost()
      else setError('Échec d’envoi. Votre réponse est conservée.')
    } finally {
      setSending(false)
    }
  }

  async function close() {
    if (!ticket) return
    setConfirmClose(false)
    setSending(true)
    setError(null)
    try {
      await closeTicket(ticket.id)
      // Maquette « allAfterClose » : retour à la liste, le ticket y apparaît « Clôturé ».
      navigate(back)
    } catch (err) {
      if (toApiError(err).kind === 'unauthenticated') sessionLost()
      else setError('La clôture n’a pas pu être enregistrée. Réessayez.')
      setSending(false)
    }
  }

  if (!ticket) {
    return (
      <SupportShell>
        <BackToTickets to={back} />
        {phase === 'loading' ? (
          <p className={s.status}>Chargement du ticket…</p>
        ) : (
          <div className={s.empty} role="alert">
            <h2>{phase === 'missing' ? 'Ticket introuvable' : 'Connexion indisponible'}</h2>
            <p>
              {phase === 'missing'
                ? 'Ce ticket n’existe pas ou ne vous est pas accessible.'
                : 'Le ticket n’a pas pu être chargé. Réessayez dans un instant.'}
            </p>
            {phase === 'offline' ? (
              <button
                type="button"
                className={s.secondary}
                onClick={() => {
                  setPhase('loading')
                  void load(() => true)
                }}
              >
                Réessayer
              </button>
            ) : null}
          </div>
        )}
      </SupportShell>
    )
  }

  const closed = ticket.status === 'closed'
  const context = ticketContext(ticket)
  const events = ticket.events.filter((e) => e.body.trim() !== '')

  return (
    <SupportShell>
      <BackToTickets to={back} />
      <div className={s.detailHead}>
        <p className={s.detailRef}>{ticket.reference}</p>
        <h1 className={s.detailTitle}>{ticket.subject}</h1>
        <StatusBadge status={ticket.status} wide />
        <p className={s.detailMeta}>
          {categoryLabel(ticket.category)} · {context}
        </p>
      </div>

      <div className={s.detail}>
        <div className={s.detailMain}>
          <ol className={s.thread} aria-label="Échanges">
            {events.map((e) => (
              <li key={e.id} className={`${s.message} ${e.mine ? '' : s.messageAgent}`}>
                <img src={e.mine ? userAvatar : agentAvatar} alt="" width={32} height={32} />
                <div>
                  <span className={s.author}>{e.mine ? 'Vous' : 'Assistance CAMPUS CONNECT'}</span>
                  <time className={s.when} dateTime={e.created_at}>
                    {formatTicketDate(e.created_at)}
                  </time>
                  <p className={s.body}>{e.body}</p>
                </div>
              </li>
            ))}
          </ol>

          {closed ? (
            <>
              <div className={s.closedNote}>
                <strong>Ce ticket est clôturé.</strong>
                <span>Les échanges restent consultables.</span>
              </div>
              <div className={s.detailActions}>
                <button type="button" className={s.secondary} onClick={() => navigate(back)}>
                  Retour à mes tickets
                </button>
              </div>
            </>
          ) : (
            <>
              <div className={s.reply}>
                <label className={s.srOnly} htmlFor="ticket-reply">
                  Votre réponse
                </label>
                <textarea
                  id="ticket-reply"
                  ref={field}
                  className={s.textarea}
                  placeholder="Écrivez votre réponse…"
                  value={reply}
                  maxLength={10000}
                  onChange={(event) => {
                    setReply(event.target.value)
                    setError(null)
                  }}
                />
              </div>
              <div className={s.errorSlot}>
                {error ? (
                  <p className={s.error} role="alert">
                    <img src={alertIcon} alt="" width={20} height={20} />
                    {error}
                  </p>
                ) : null}
              </div>
              <div className={s.detailActions}>
                <button
                  type="button"
                  className={s.primary}
                  onClick={send}
                  disabled={sending}
                  aria-busy={sending || undefined}
                >
                  {reply.trim() ? 'Envoyer la réponse' : 'Envoyer une réponse'}
                </button>
                <button
                  type="button"
                  className={s.danger}
                  onClick={() => setConfirmClose(true)}
                  disabled={sending}
                >
                  Clôturer le ticket
                </button>
              </div>
            </>
          )}
        </div>

        <aside className={s.info} aria-labelledby="ticket-info">
          <h2 id="ticket-info">Informations du ticket</h2>
          <dl>
            <div>
              <dt>Référence</dt>
              <dd>{ticket.reference}</dd>
            </div>
            <div>
              <dt>Contexte</dt>
              <dd>{context}</dd>
            </div>
            <div>
              <dt>Catégorie</dt>
              <dd>{categoryLabel(ticket.category)}</dd>
            </div>
          </dl>
        </aside>
      </div>

      {confirmClose ? (
        <SupportDialog
          title="Clôturer ce ticket ?"
          text="Confirmez la résolution de votre demande."
          onClose={() => setConfirmClose(false)}
        >
          <button type="button" className={s.danger} onClick={close}>
            Confirmer la clôture
          </button>
          <button type="button" className={s.plain} onClick={() => setConfirmClose(false)}>
            Annuler
          </button>
        </SupportDialog>
      ) : null}
    </SupportShell>
  )
}
