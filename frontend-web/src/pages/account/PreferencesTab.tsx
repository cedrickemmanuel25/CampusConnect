import { useCallback, useEffect, useState } from 'react'
import { Icon } from '@/components/ui/Icon'
import {
  ALERT_CATEGORIES,
  getPreferences,
  matrixFromPreferences,
  matrixToPreferences,
  savePreferences,
  type AlertCategoryId,
  type AlertMatrix,
} from '@/services/api/account'
import { toApiError } from '@/services/http/client'
import { useAccount } from './accountContext'
import { AbandonDialog, Banner } from './ui'
import s from './account.module.css'

type Outcome = { tone: 'success' | 'danger'; text: string } | null

/**
 * ACC-09 Web, onglet Préférences (maquettes « preferences », « prefdirty », « prefsaved »,
 * « prefabandon », « prefplanning », « prefvalidation », « prefannonces »). Correspondance avec les
 * préférences du serveur (type d'événement × canal) : KNOWN_ISSUES §H2.
 */
export function PreferencesTab() {
  const { setDirty, sessionLost } = useAccount()
  const [saved, setSaved] = useState<AlertMatrix | null>(null)
  const [matrix, setMatrix] = useState<AlertMatrix | null>(null)
  const [phase, setPhase] = useState<'loading' | 'ready' | 'offline'>('loading')
  const [saving, setSaving] = useState(false)
  const [outcome, setOutcome] = useState<Outcome>(null)
  const [confirmCancel, setConfirmCancel] = useState(false)

  const fetchPreferences = useCallback(
    (alive: () => boolean) =>
      getPreferences()
        .then((prefs) => {
          if (!alive()) return
          const m = matrixFromPreferences(prefs)
          setSaved(m)
          setMatrix(m)
          setPhase('ready')
        })
        .catch((error: unknown) => {
          if (!alive()) return
          if (toApiError(error).kind === 'unauthenticated') sessionLost()
          else setPhase('offline')
        }),
    [sessionLost],
  )

  useEffect(() => {
    let alive = true
    void fetchPreferences(() => alive)
    return () => {
      alive = false
    }
    // Chargement initial seulement.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  function retry() {
    setPhase('loading')
    void fetchPreferences(() => true)
  }

  const dirty = !!matrix && !!saved && JSON.stringify(matrix) !== JSON.stringify(saved)
  useEffect(() => setDirty(dirty), [dirty, setDirty])
  useEffect(() => () => setDirty(false), [setDirty])

  function update(next: AlertMatrix) {
    setMatrix(next)
    setOutcome(null)
  }

  function toggle(column: 'inApp' | 'byEmail', id: AlertCategoryId) {
    if (!matrix) return
    update({ ...matrix, [column]: { ...matrix[column], [id]: !matrix[column][id] } })
  }

  async function save() {
    if (!matrix) return
    setSaving(true)
    setOutcome(null)
    try {
      await savePreferences(matrixToPreferences(matrix))
      setSaved(matrix)
      setOutcome({ tone: 'success', text: 'Préférences enregistrées avec succès.' })
    } catch (error) {
      if (toApiError(error).kind === 'unauthenticated') return sessionLost()
      setOutcome({ tone: 'danger', text: 'Échec de sauvegarde. Vos choix sont conservés.' })
    } finally {
      setSaving(false)
    }
  }

  return (
    <>
      <h2 className={s.sectionTitle}>Préférences</h2>
      <p className={s.intro}>
        Choisissez les notifications facultatives que vous souhaitez recevoir.
      </p>

      {!matrix ? (
        phase === 'offline' ? (
          <>
            <p className={s.status} role="alert">
              Connexion indisponible. Vérifiez votre connexion, puis réessayez.
            </p>
            <div className={s.actions}>
              <button type="button" className={`${s.button} ${s.secondary}`} onClick={retry}>
                Réessayer
              </button>
            </div>
          </>
        ) : (
          <p className={s.status} role="status">
            Chargement de vos préférences…
          </p>
        )
      ) : (
        <>
          <h3 className={s.prefTitle}>Canaux de notification</h3>
          <div className={s.channels}>
            <div className={s.channel}>
              <Icon name="bell" size={22} />
              <div>
                <strong>Notifications dans CAMPUS CONNECT</strong>
                <small>Consultez vos alertes depuis votre espace personnel.</small>
              </div>
              <span className={s.pill}>Actif</span>
            </div>
            <div className={s.channel}>
              <span />
              <div>
                <strong id="pref-email">Notifications par e-mail</strong>
                <small>Recevez les alertes autorisées sur votre adresse e-mail.</small>
              </div>
              <button
                type="button"
                role="switch"
                className={s.switch}
                aria-checked={matrix.email}
                aria-labelledby="pref-email"
                onClick={() => update({ ...matrix, email: !matrix.email })}
              />
            </div>
          </div>

          <h3 className={s.prefTitle} style={{ marginTop: 21 }}>
            Catégories de notifications
          </h3>
          <p className={s.prefLead}>
            Personnalisez les alertes facultatives disponibles pour votre compte.
          </p>
          <table className={s.matrix}>
            <thead>
              <tr>
                <th scope="col">Type de notification</th>
                <th scope="col" className={s.col}>
                  Dans l’application
                </th>
                <th scope="col" className={s.colEmail}>
                  E-mail
                </th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td>
                  <strong>Sécurité et alertes obligatoires</strong>
                  <small>Toujours actives selon la politique applicable</small>
                </td>
                <td className={s.col}>
                  <Check
                    checked
                    disabled
                    label="Sécurité et alertes obligatoires, dans l’application"
                  />
                </td>
                <td className={s.colEmail}>
                  <Check checked disabled label="Sécurité et alertes obligatoires, par e-mail" />
                </td>
              </tr>
              {ALERT_CATEGORIES.map((c) => (
                <tr key={c.id}>
                  <td>
                    <strong>{c.label}</strong>
                    <small>{c.description}</small>
                  </td>
                  <td className={s.col}>
                    <Check
                      checked={matrix.inApp[c.id]}
                      label={`${c.label}, dans l’application`}
                      onChange={() => toggle('inApp', c.id)}
                    />
                  </td>
                  <td className={s.colEmail}>
                    <Check
                      checked={matrix.email && matrix.byEmail[c.id]}
                      disabled={!matrix.email}
                      hideCheck={!matrix.email}
                      label={`${c.label}, par e-mail`}
                      onChange={() => toggle('byEmail', c.id)}
                    />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>

          <div className={s.prefActions}>
            <button
              type="button"
              className={`${s.button} ${s.primary}`}
              style={{ width: 245 }}
              onClick={() => void save()}
              disabled={saving}
              aria-busy={saving || undefined}
            >
              Enregistrer les préférences
            </button>
            <button
              type="button"
              className={`${s.button} ${s.secondary}`}
              style={{ width: 98 }}
              onClick={() => (dirty ? setConfirmCancel(true) : setOutcome(null))}
            >
              Annuler
            </button>
            <p className={s.note}>Les alertes obligatoires ne sont pas désactivables.</p>
          </div>
          {outcome && <Banner tone={outcome.tone}>{outcome.text}</Banner>}
        </>
      )}

      {confirmCancel && (
        <AbandonDialog
          onStay={() => setConfirmCancel(false)}
          onLeave={() => {
            setConfirmCancel(false)
            setMatrix(saved)
            setOutcome(null)
          }}
        />
      )}
    </>
  )
}

/** Case 18 px de la matrice (r = 4) ; une case désactivée est grisée. */
function Check({
  checked,
  label,
  onChange,
  disabled = false,
  hideCheck = false,
}: {
  checked: boolean
  label: string
  onChange?: () => void
  disabled?: boolean
  hideCheck?: boolean
}) {
  return (
    <button
      type="button"
      role="checkbox"
      className={s.check}
      aria-checked={hideCheck ? false : checked}
      aria-label={label}
      disabled={disabled}
      onClick={onChange}
    />
  )
}
