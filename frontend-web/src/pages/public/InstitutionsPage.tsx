import { useEffect, useRef, useState, type FormEvent } from 'react'
import campus from '@/assets/public/photos/campus-conceptuel.jpg'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { Button, ButtonLink } from '@/components/ui/Button'
import { Container } from '@/components/ui/Container'
import {
  fetchPublicInstitution,
  fetchPublicInstitutions,
  type PublicInstitution,
} from '@/services/api/publicSite'
import styles from './InstitutionsPage.module.css'

type Filters = { q: string; city: string }
type Status = 'loading' | 'ready' | 'error'

const NO_FILTERS: Filters = { q: '', city: '' }

/**
 * PUB-03 — Établissements participants (Web/Public/PUB-03/Desktop 54879:15994, Tablette 54879:16057,
 * Mobile Web 54879:16112). Annuaire « PUB-03 / Annuaire / … » : états Tous, Nom, Ville, Sans résultat,
 * Aucun établissement, Fiche retirée.
 * Les fiches viennent exclusivement de l'API publique (GET /public/institutions) : les « fiches fictives
 * de démonstration » de la maquette ne sont pas reprises.
 */
export function InstitutionsPage() {
  const [query, setQuery] = useState('')
  const [city, setCity] = useState('')
  const [applied, setApplied] = useState<Filters>(NO_FILTERS)
  const [status, setStatus] = useState<Status>('loading')
  const [items, setItems] = useState<PublicInstitution[]>([])
  const [cities, setCities] = useState<string[]>([])
  const [withdrawn, setWithdrawn] = useState(false)
  const [detail, setDetail] = useState<PublicInstitution | null>(null)
  const opener = useRef<HTMLButtonElement | null>(null)

  useEffect(() => {
    const controller = new AbortController()
    fetchPublicInstitutions(applied, controller.signal)
      .then((result) => {
        setItems(result)
        setStatus('ready')
        // Liste des villes : celles des fiches publiées (aucun service dédié dans l'API).
        if (!applied.q && !applied.city) {
          setCities(
            [...new Set(result.map((i) => i.city).filter((c): c is string => Boolean(c)))].sort(
              (a, b) => a.localeCompare(b, 'fr'),
            ),
          )
        }
      })
      .catch(() => {
        if (!controller.signal.aborted) setStatus('error')
      })
    return () => controller.abort()
  }, [applied])

  function apply(next: Filters) {
    setStatus('loading')
    setWithdrawn(false)
    setApplied(next)
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    apply({ q: query.trim(), city })
  }

  function onReset() {
    setQuery('')
    setCity('')
    apply(NO_FILTERS)
  }

  async function openDetail(institution: PublicInstitution, button: HTMLButtonElement) {
    opener.current = button
    setDetail(institution)
    try {
      // Vérifie que la fiche est toujours publiée (retrait ou suspension → 404).
      setDetail(await fetchPublicInstitution(institution.slug))
    } catch (error) {
      if ((error as { response?: { status?: number } }).response?.status === 404) {
        setDetail(null)
        setItems((list) => list.filter((i) => i.slug !== institution.slug))
        setWithdrawn(true)
      }
    }
  }

  const filtered = Boolean(applied.q || applied.city)
  const empty = status === 'ready' && items.length === 0
  const resultsTitle = empty
    ? filtered
      ? 'Aucun résultat'
      : 'Les établissements participants'
    : withdrawn
      ? 'Établissements disponibles'
      : 'Établissements participants'

  return (
    <>
      {/* Hero / Annuaire */}
      <section className={styles.hero} aria-labelledby="pub03-titre">
        <img className={styles.heroPhoto} src={campus} alt="" />
        <Container className={styles.heroInner}>
          <span className={styles.accent} aria-hidden="true" />
          <h1 id="pub03-titre" className={styles.heroTitle}>
            Trouvez votre établissement.
          </h1>
          <p className={styles.heroText}>
            Découvrez les universités et grandes écoles qui rejoignent Campus Connect.
          </p>
        </Container>
      </section>

      {/* Annuaire interactif */}
      <section id="annuaire" className={styles.directory} aria-labelledby="annuaire-titre">
        <Container className={styles.directoryInner}>
          <h2 id="annuaire-titre" className={styles.directoryTitle}>
            Trouver mon établissement
          </h2>
          <form className={styles.filters} role="search" onSubmit={onSubmit}>
            <label className={styles.field}>
              <span className={styles.srOnly}>Nom de l’établissement</span>
              <input
                type="search"
                className={styles.input}
                placeholder="Rechercher par nom"
                value={query}
                maxLength={100}
                onChange={(e) => setQuery(e.target.value)}
              />
            </label>
            <label className={`${styles.field} ${styles.cityField}`}>
              <span className={styles.srOnly}>Ville</span>
              <select
                className={styles.select}
                value={city}
                onChange={(e) => {
                  setCity(e.target.value)
                  apply({ q: query.trim(), city: e.target.value })
                }}
              >
                <option value="">Toutes les villes</option>
                {cities.map((c) => (
                  <option key={c} value={c}>
                    {c}
                  </option>
                ))}
              </select>
              <span className={styles.chevron} aria-hidden="true">
                ▾
              </span>
            </label>
            <Button type="submit" variant="primary" className={styles.search}>
              Rechercher
            </Button>
          </form>
          <button type="button" className={styles.reset} onClick={onReset}>
            Réinitialiser les filtres
          </button>

          <div className={styles.results} aria-live="polite" aria-busy={status === 'loading'}>
            {status !== 'loading' && status !== 'error' && (
              <h3 className={styles.resultsTitle}>{resultsTitle}</h3>
            )}

            {status === 'error' && (
              <p className={styles.info}>
                L’annuaire est momentanément indisponible. Réessayez dans quelques instants.
              </p>
            )}

            {status === 'ready' && items.length > 0 && (
              <ul className={styles.cards}>
                {items.map((institution) => (
                  <li key={institution.slug}>
                    <button
                      type="button"
                      className={styles.card}
                      aria-haspopup="dialog"
                      onClick={(e) => void openDetail(institution, e.currentTarget)}
                    >
                      {institution.type && (
                        <span className={styles.cardType}>{institution.type}</span>
                      )}
                      <span className={styles.cardName}>{institution.name}</span>
                      {institution.city && (
                        <span className={styles.cardCity}>{institution.city}</span>
                      )}
                      <span className={styles.cardRule} aria-hidden="true" />
                      <span className={styles.cardAction}>Découvrir l’établissement →</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}

            {empty && (
              <div className={styles.empty}>
                <p className={styles.emptyTitle}>
                  {filtered
                    ? 'Nous n’avons trouvé aucun établissement.'
                    : 'Aucun établissement n’est encore publié.'}
                </p>
                <p className={styles.emptyText}>
                  {filtered
                    ? 'Vérifiez le nom saisi ou essayez une autre ville.'
                    : 'Revenez prochainement pour découvrir les établissements participants.'}
                </p>
                <ButtonLink
                  variant="primary"
                  size={42}
                  to={publicRoutes.contact}
                  className={styles.emptyButton}
                >
                  Contacter Campus Connect
                </ButtonLink>
              </div>
            )}

            {withdrawn && status === 'ready' && (
              <p className={styles.info}>Une fiche n’est plus disponible dans l’annuaire.</p>
            )}
          </div>
        </Container>
      </section>

      {/* Votre établissement n'est pas dans la liste ? */}
      <section className={styles.join} aria-labelledby="absent-titre">
        <Container>
          <h2 id="absent-titre" className={styles.joinTitle}>
            Votre établissement n’est pas dans la liste ?
          </h2>
          <p className={styles.joinText}>
            Contactez-nous pour en savoir plus sur la participation de votre établissement à Campus
            Connect.
          </p>
          <ButtonLink
            variant="primary"
            size={48}
            to={publicRoutes.contact}
            className={styles.joinButton}
          >
            Contacter Campus Connect
          </ButtonLink>
        </Container>
      </section>

      <InstitutionDetail
        institution={detail}
        onClose={() => {
          setDetail(null)
          requestAnimationFrame(() => opener.current?.focus())
        }}
      />
    </>
  )
}

/** « PUB-03 / Fiche publique / … » (54879:16539) : superposition centrée, sans voile. */
function InstitutionDetail({
  institution,
  onClose,
}: {
  institution: PublicInstitution | null
  onClose: () => void
}) {
  const dialog = useRef<HTMLDialogElement>(null)
  const [shown, setShown] = useState(institution)
  if (institution && institution !== shown) setShown(institution)

  useEffect(() => {
    const d = dialog.current
    if (!d) return
    if (institution && !d.open) d.showModal()
    else if (!institution && d.open) d.close()
  }, [institution])

  return (
    <dialog
      ref={dialog}
      className={styles.dialog}
      aria-labelledby="fiche-publique-nom"
      onCancel={(e) => {
        e.preventDefault()
        onClose()
      }}
    >
      {shown && (
        <div className={styles.detail}>
          {shown.type && <p className={styles.detailType}>{shown.type}</p>}
          <h2 id="fiche-publique-nom" className={styles.detailName}>
            {shown.name}
          </h2>
          {shown.city && <p className={styles.detailCity}>{shown.city}</p>}
          <span className={styles.detailRule} aria-hidden="true" />
          {shown.description && <p className={styles.detailDescription}>{shown.description}</p>}
          <ButtonLink
            variant="primary"
            size={46}
            block
            to={publicRoutes.join}
            className={styles.detailJoin}
          >
            Rejoindre cet établissement
          </ButtonLink>
          <Button variant="secondary" block className={styles.detailClose} onClick={onClose}>
            Fermer
          </Button>
        </div>
      )}
    </dialog>
  )
}
