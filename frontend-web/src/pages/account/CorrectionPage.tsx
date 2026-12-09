import { useEffect, useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import { Icon } from '@/components/ui/Icon'
import { requestCorrection } from '@/services/api/account'
import { toApiError } from '@/services/http/client'
import { useAccount } from './accountContext'
import { Banner } from './ui'
import s from './account.module.css'

/** Informations institutionnelles pouvant faire l'objet d'une demande (identiques au mobile). */
const FIELDS = [
  'Nom complet',
  'Établissement',
  'Référence institutionnelle',
  'Formation',
  'Rôle attribué',
] as const

/**
 * ACC-09 Web, correction administrative (maquettes « correction », « correctionfilled »,
 * « correctionsent ») : la demande devient un ticket de support (KNOWN_ISSUES §H2).
 */
export function CorrectionPage() {
  const { memberships, setDirty, sessionLost } = useAccount()
  const navigate = useNavigate()
  const [field, setField] = useState('')
  const [description, setDescription] = useState('')
  const [sending, setSending] = useState(false)
  const [sent, setSent] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const dirty = !sent && (field !== '' || description.trim() !== '')
  useEffect(() => setDirty(dirty), [dirty, setDirty])
  useEffect(() => () => setDirty(false), [setDirty])

  async function submit(event: FormEvent) {
    event.preventDefault()
    if (!field || !description.trim()) return
    setSending(true)
    setError(null)
    try {
      await requestCorrection({
        field,
        description: description.trim(),
        // Établissement joint seulement s'il n'y a pas d'ambiguïté.
        institutionId: memberships.length === 1 ? memberships[0].institution.id : undefined,
      })
      setSent(true)
    } catch (e) {
      const err = toApiError(e)
      if (err.kind === 'unauthenticated') return sessionLost()
      setError(
        err.kind === 'rate-limited'
          ? 'Trop de demandes envoyées. Réessayez dans quelques minutes.'
          : 'Envoi impossible. Vérifiez votre connexion. Les informations saisies sont conservées.',
      )
    } finally {
      setSending(false)
    }
  }

  return (
    <>
      <h2 className={s.sectionTitle}>Correction administrative</h2>
      <p className={s.intro}>Signalez une erreur dans vos informations institutionnelles.</p>
      <button
        type="button"
        className={s.textLink}
        style={{ marginTop: 14 }}
        onClick={() => navigate(accountRoutes.profile)}
      >
        ← Retour au profil
      </button>

      <div className={s.infoBox}>
        <Icon name="help" size={22} />
        <div>
          <strong>Les informations institutionnelles sont protégées.</strong>
          <span>Votre demande sera examinée par le service habilité avant toute modification.</span>
        </div>
      </div>

      {sent ? (
        <div className={s.sent} role="status">
          <Icon name="check" size={22} />
          <div>
            <h2>Demande transmise</h2>
            <p>Votre demande de correction a été transmise au service habilité.</p>
            <button
              type="button"
              className={`${s.button} ${s.primary}`}
              onClick={() => navigate(accountRoutes.profile)}
            >
              Retour au profil
            </button>
          </div>
        </div>
      ) : (
        <form className={s.correctionForm} onSubmit={submit} noValidate>
          <div className={s.field}>
            <label className={s.label} htmlFor="corr-field">
              Information concernée *
            </label>
            <select
              id="corr-field"
              className={`${s.input} ${s.select}`}
              value={field}
              onChange={(e) => setField(e.target.value)}
              required
            >
              <option value="">Sélectionner une information</option>
              {FIELDS.map((f) => (
                <option key={f} value={f}>
                  {f}
                </option>
              ))}
            </select>
          </div>
          <div className={s.field}>
            <label className={s.label} htmlFor="corr-description" style={{ marginBottom: 2 }}>
              Description de la demande *
            </label>
            <textarea
              id="corr-description"
              className={`${s.input} ${s.textarea}`}
              placeholder="Indiquez les informations incorrectes et la correction souhaitée."
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              maxLength={5000}
              required
            />
          </div>
          <p className={s.note} style={{ marginTop: 7 }}>
            Les champs marqués d’un astérisque sont obligatoires.
          </p>
          <div className={s.actions} style={{ marginTop: 2 }}>
            <button
              type="submit"
              className={`${s.button} ${s.primary}`}
              style={{ width: 200 }}
              disabled={sending || !field || !description.trim()}
              aria-busy={sending || undefined}
            >
              Envoyer la demande
            </button>
            <button
              type="button"
              className={`${s.button} ${s.secondary}`}
              style={{ width: 98 }}
              onClick={() => navigate(accountRoutes.profile)}
            >
              Annuler
            </button>
          </div>
          {error && <Banner tone="danger">{error}</Banner>}
        </form>
      )}
    </>
  )
}
