import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import arrowIcon from '@/assets/support/fleche.svg'
import tileIcon from '@/assets/support/tuile-message.svg'
import { accountRoutes, ticketRoute } from '@/components/navigation/accountRoutes'
import { authRoutes } from '@/components/navigation/authRoutes'
import {
  TICKET_FILTERS,
  categoryLabel,
  formatTicketDate,
  listTickets,
  type Ticket,
  filterFromParam,
  ticketsLocation,
  type TicketFilter,
} from '@/services/api/support'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import { StatusBadge, SupportShell } from './SupportShell'
import s from './support.module.css'

/**
 * ACC-12 Mes tickets, Web (maquette all 54624:13317) : filtres Tous / Ouverts / En cours / Clôturés,
 * lignes référence, objet, catégorie, dernière activité et statut ; « + Nouveau ticket ».
 */
export function TicketsPage() {
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const filter = filterFromParam(params.get('filtre'))
  const [tickets, setTickets] = useState<Ticket[]>([])
  const [cursor, setCursor] = useState<string | null>(null)
  const [phase, setPhase] = useState<'loading' | 'ready' | 'offline'>('loading')
  const [more, setMore] = useState(false)

  const sessionLost = useCallback(() => {
    setReturnTo(ticketsLocation(filter))
    navigate(authRoutes.login, { replace: true })
  }, [navigate, filter])

  const load = useCallback(
    (alive: () => boolean) =>
      listTickets({ filter })
        .then((page) => {
          if (!alive()) return
          setTickets(page.tickets)
          setCursor(page.next_cursor)
          setPhase('ready')
        })
        .catch((error: unknown) => {
          if (!alive()) return
          if (toApiError(error).kind === 'unauthenticated') sessionLost()
          else setPhase('offline')
        }),
    [filter, sessionLost],
  )

  useEffect(() => {
    document.title = 'Mes tickets · CAMPUS CONNECT'
    let alive = true
    void load(() => alive)
    return () => {
      alive = false
    }
  }, [load])

  function select(next: TicketFilter) {
    if (next === filter) return
    setPhase('loading')
    const param = TICKET_FILTERS.find((f) => f.id === next)?.param
    setParams(param ? { filtre: param } : {}, { replace: true })
  }

  async function loadMore() {
    if (!cursor || more) return
    setMore(true)
    try {
      const page = await listTickets({ filter, cursor })
      setTickets((current) => [
        ...current,
        ...page.tickets.filter((t) => !current.some((c) => c.id === t.id)),
      ])
      setCursor(page.next_cursor)
    } catch (error) {
      if (toApiError(error).kind === 'unauthenticated') sessionLost()
    } finally {
      setMore(false)
    }
  }

  return (
    <SupportShell>
      <div className={s.head}>
        <div>
          <h1 className={s.title}>Mes tickets</h1>
          <span className={s.mark} aria-hidden="true" />
          <p className={s.lead}>Retrouvez vos demandes et leurs échanges.</p>
        </div>
        <Link className={`${s.primary} ${s.newButton}`} to={accountRoutes.newTicket}>
          + Nouveau ticket
        </Link>
      </div>

      <div className={s.tabs} role="tablist" aria-label="Filtrer par statut">
        {TICKET_FILTERS.map((f) => (
          <button
            key={f.id}
            type="button"
            role="tab"
            className={s.tab}
            aria-selected={f.id === filter}
            style={{ width: { all: 104, open: 115, progress: 120, closed: 120 }[f.id] }}
            onClick={() => select(f.id)}
          >
            {f.label}
          </button>
        ))}
      </div>

      <div className={s.listArea} aria-busy={phase === 'loading'}>
        {phase === 'loading' ? (
          <p className={s.status}>Chargement des tickets…</p>
        ) : phase === 'offline' ? (
          <div className={s.empty} role="alert">
            <h2>Connexion indisponible</h2>
            <p>Vos tickets n’ont pas pu être chargés. Réessayez dans un instant.</p>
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
          </div>
        ) : tickets.length === 0 ? (
          <div className={s.empty}>
            <h2>Aucun ticket</h2>
            <p>
              {filter === 'all'
                ? 'Vos demandes d’assistance apparaîtront ici.'
                : 'Aucun ticket ne correspond à ce filtre.'}
            </p>
          </div>
        ) : (
          <>
            <div className={s.columns} aria-hidden="true">
              <span>Objet / référence</span>
              <span>Dernière activité</span>
              <span>Statut</span>
            </div>
            <ul className={s.rows}>
              {tickets.map((t) => (
                <li key={t.id}>
                  <Link className={s.row} to={ticketRoute(t.id)} state={{ filter }}>
                    <img src={tileIcon} alt="" width={44} height={44} />
                    <span className={s.rowMain}>
                      <span className={s.ref}>{t.reference}</span>
                      <span className={s.subject}>{t.subject}</span>
                      <span className={s.meta}>{categoryLabel(t.category)}</span>
                    </span>
                    <span className={s.rowDate}>
                      <span className={s.srOnly}>Dernière activité : </span>
                      {formatTicketDate(t.updated_at)}
                    </span>
                    <StatusBadge status={t.status} />
                    <img src={arrowIcon} alt="" width={18} height={18} />
                  </Link>
                </li>
              ))}
            </ul>
            {cursor ? (
              <button
                type="button"
                className={`${s.secondary} ${s.more}`}
                onClick={loadMore}
                disabled={more}
                aria-busy={more || undefined}
              >
                Afficher les tickets suivants
              </button>
            ) : null}
          </>
        )}
      </div>
      <p className={s.note}>Seules vos demandes sont affichées.</p>
    </SupportShell>
  )
}
