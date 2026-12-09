import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router'
import { accountRoutes } from '@/components/navigation/accountRoutes'
import {
  AVATAR_ACCEPT,
  changeAvatar,
  fullName,
  updateProfile,
  type InstitutionMembership,
  type Profile,
} from '@/services/api/account'
import { toApiError } from '@/services/http/client'
import { useAccount } from './accountContext'
import { AbandonDialog, Avatar, Banner, Dialog } from './ui'
import s from './account.module.css'

const MAX_AVATAR_BYTES = 20 * 1024 * 1024
const AVATAR_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp']
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
// Mêmes règles que PATCH /me/profile.
const PHONE = /^\+?[0-9 ().-]{6,32}$/

type Outcome = { tone: 'success' | 'danger'; text: string } | null

/**
 * ACC-09 Web, onglet Profil (maquettes « profil », « saisie », « enregistre », « erreur », « abandon »,
 * « avatar » et variantes enseignant / données académiques). Seuls l'e-mail et le téléphone sont
 * modifiables ; le nom et le rattachement restent gérés par le service habilité.
 */
export function ProfileTab() {
  const { profile, setProfile, memberships, setDirty, sessionLost } = useAccount()
  const navigate = useNavigate()
  const [email, setEmail] = useState(profile.email)
  const [phone, setPhone] = useState(profile.phone ?? '')
  const [errors, setErrors] = useState<{ email?: string; phone?: string }>({})
  const [saving, setSaving] = useState(false)
  const [outcome, setOutcome] = useState<Outcome>(null)
  const [confirmCancel, setConfirmCancel] = useState(false)
  const [photoOpen, setPhotoOpen] = useState(false)

  const dirty = email.trim() !== profile.email || phone.trim() !== (profile.phone ?? '')
  useEffect(() => setDirty(dirty), [dirty, setDirty])
  useEffect(() => () => setDirty(false), [setDirty])

  const teacher = memberships.find((m) => m.kind === 'teacher' && m.speciality)

  function reset() {
    setEmail(profile.email)
    setPhone(profile.phone ?? '')
    setErrors({})
    setOutcome(null)
  }

  async function submit(event: FormEvent) {
    event.preventDefault()
    const next = {
      email: EMAIL.test(email.trim()) ? undefined : 'Veuillez saisir une adresse e-mail valide.',
      phone:
        phone.trim() === '' || PHONE.test(phone.trim())
          ? undefined
          : 'Veuillez saisir un numéro de téléphone valide.',
    }
    setErrors(next)
    setOutcome(null)
    if (next.email || next.phone) return
    setSaving(true)
    try {
      const result = await updateProfile({
        email: email.trim(),
        phone: phone.trim() === '' ? null : phone.trim(),
      })
      setProfile(result.profile)
      setEmail(result.profile.email)
      setPhone(result.profile.phone ?? '')
      setOutcome({
        tone: 'success',
        text: result.verificationSent
          ? 'Vos modifications ont été enregistrées. Confirmez votre nouvelle adresse avec le lien reçu par e-mail.'
          : 'Vos modifications ont été enregistrées.',
      })
    } catch (error) {
      const err = toApiError(error)
      if (err.kind === 'unauthenticated') return sessionLost()
      if (err.kind === 'validation' && (err.fields?.email || err.fields?.phone)) {
        // Messages du serveur (rédigés pour l'utilisateur) : adresse déjà utilisée, format…
        setErrors({ email: err.fields?.email?.[0], phone: err.fields?.phone?.[0] })
        return
      }
      setOutcome({ tone: 'danger', text: 'Échec de sauvegarde. Vos saisies sont conservées.' })
    } finally {
      setSaving(false)
    }
  }

  return (
    <>
      <h2 className={s.sectionTitle}>Profil personnel</h2>
      <p className={s.intro}>Gérez vos informations personnelles et vos coordonnées.</p>

      <form
        className={`${s.profileGrid} ${teacher ? s.teacherGrid : ''}`}
        onSubmit={submit}
        noValidate
      >
        <div className={s.fields}>
          <div className={s.field}>
            <span className={s.label} id="acc-name">
              Nom complet
            </span>
            <div className={s.locked} aria-labelledby="acc-name">
              <span>{fullName(profile) || 'Non renseigné'}</span>
              <small>Protégé</small>
            </div>
          </div>
          <TextField
            id="acc-email"
            label="Adresse e-mail"
            type="email"
            autoComplete="email"
            value={email}
            onChange={setEmail}
            error={errors.email}
          />
          <TextField
            id="acc-phone"
            label="Numéro de téléphone"
            type="tel"
            autoComplete="tel"
            value={phone}
            onChange={setPhone}
            error={errors.phone}
          />
          <p className={s.note}>
            La modification de vos coordonnées ne change pas vos droits d’accès.
          </p>
          <div className={s.actions} style={{ marginTop: 0 }}>
            <button
              type="submit"
              className={`${s.button} ${s.primary}`}
              style={{ width: 255 }}
              disabled={saving}
              aria-busy={saving || undefined}
            >
              Enregistrer les modifications
            </button>
            <button
              type="button"
              className={`${s.button} ${s.secondary}`}
              style={{ width: 96 }}
              onClick={() => (dirty ? setConfirmCancel(true) : reset())}
            >
              Annuler
            </button>
          </div>
        </div>

        {teacher ? (
          <div className={s.fields}>
            <PhotoBlock compact profile={profile} onOpen={() => setPhotoOpen(true)} />
            <div className={s.field}>
              <span className={s.label} id="acc-speciality">
                Spécialité
              </span>
              <div className={s.locked} aria-labelledby="acc-speciality">
                <span>{teacher.speciality}</span>
                <small>Protégé</small>
              </div>
            </div>
          </div>
        ) : (
          <PhotoBlock profile={profile} onOpen={() => setPhotoOpen(true)} />
        )}
      </form>

      <Affiliation
        memberships={memberships}
        onCorrection={() => navigate(accountRoutes.correction)}
      />

      {outcome && <Banner tone={outcome.tone}>{outcome.text}</Banner>}

      {confirmCancel && (
        <AbandonDialog
          onStay={() => setConfirmCancel(false)}
          onLeave={() => {
            setConfirmCancel(false)
            reset()
          }}
        />
      )}
      {photoOpen && (
        <PhotoDialog
          profile={profile}
          onClose={() => setPhotoOpen(false)}
          onSaved={(p) => {
            setProfile(p)
            setPhotoOpen(false)
            setOutcome({ tone: 'success', text: 'Votre photo de profil a été mise à jour.' })
          }}
          onSessionLost={sessionLost}
        />
      )}
    </>
  )
}

function TextField({
  id,
  label,
  type,
  autoComplete,
  value,
  onChange,
  error,
}: {
  id: string
  label: string
  type: string
  autoComplete: string
  value: string
  onChange: (value: string) => void
  error?: string
}) {
  return (
    <div className={s.field}>
      <label className={s.label} htmlFor={id}>
        {label}
      </label>
      <input
        id={id}
        className={`${s.input} ${error ? s.inputError : ''}`}
        type={type}
        autoComplete={autoComplete}
        value={value}
        onChange={(e) => onChange(e.target.value)}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? `${id}-error` : undefined}
      />
      {error && (
        <p className={s.fieldError} id={`${id}-error`}>
          {error}
        </p>
      )}
    </div>
  )
}

function PhotoBlock({
  profile,
  onOpen,
  compact = false,
}: {
  profile: Profile
  onOpen: () => void
  compact?: boolean
}) {
  if (compact)
    return (
      <div className={s.photoCompact}>
        <p className={s.photoLabel}>Photo de profil</p>
        <Avatar profile={profile} size={64} />
        <div>
          <button
            type="button"
            className={`${s.button} ${s.secondary} ${s.photoButton}`}
            onClick={onOpen}
          >
            Modifier la photo
          </button>
          <p className={s.photoHint}>Photo facultative</p>
        </div>
      </div>
    )
  return (
    <div className={s.photo}>
      <p className={s.photoLabel}>Photo de profil</p>
      <Avatar profile={profile} size={170} />
      <button
        type="button"
        className={`${s.button} ${s.secondary} ${s.photoButton}`}
        onClick={onOpen}
      >
        Modifier la photo
      </button>
      <p className={s.photoHint}>Photo facultative</p>
    </div>
  )
}

const REFERENCE_LABEL: Record<InstitutionMembership['kind'], string> = {
  student: 'Matricule protégé',
  teacher: 'Référence professionnelle',
  member: 'Référence protégée',
}

function Affiliation({
  memberships,
  onCorrection,
}: {
  memberships: InstitutionMembership[]
  onCorrection: () => void
}) {
  return (
    <section aria-labelledby="acc-affiliation">
      <div className={s.affiliationHead}>
        <h2 id="acc-affiliation">Rattachement institutionnel</h2>
        <span className={s.pill}>Lecture seule</span>
      </div>
      <div className={s.dataCard}>
        {memberships.length === 0 ? (
          <p className={s.dataEmpty}>Aucun rattachement actif</p>
        ) : (
          memberships.map((m) => {
            const sub =
              m.kind === 'student'
                ? m.program
                : m.kind === 'teacher' && m.speciality
                  ? `Spécialité : ${m.speciality}`
                  : null
            return (
              <dl className={s.dataRow} key={m.institution.id} style={{ margin: 0 }}>
                <div>
                  <dt>Établissement</dt>
                  <dd>{m.institution.name ?? 'Non renseigné'}</dd>
                </div>
                <div>
                  <dt>Rôle attribué</dt>
                  <dd>
                    {m.roles.length > 0 ? m.roles.join(', ') : 'Non renseigné'}
                    {sub && <span className={s.dataSub}>{sub}</span>}
                  </dd>
                </div>
                <div>
                  <dt>{REFERENCE_LABEL[m.kind]}</dt>
                  <dd>{m.reference ?? 'Non renseigné'}</dd>
                </div>
              </dl>
            )
          })
        )}
        <div className={s.dataFoot}>
          <p>Ces informations sont gérées par le service habilité.</p>
          <button
            type="button"
            className={`${s.button} ${s.secondary}`}
            style={{ width: 240, height: 37 }}
            onClick={onCorrection}
          >
            Demander une correction
          </button>
        </div>
      </div>
    </section>
  )
}

/** Dialogue « Modifier la photo de profil » : dépôt analysé côté serveur, puis association au compte. */
function PhotoDialog({
  profile,
  onClose,
  onSaved,
  onSessionLost,
}: {
  profile: Profile
  onClose: () => void
  onSaved: (profile: Profile) => void
  onSessionLost: () => void
}) {
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function pick(file: File | undefined) {
    if (!file) return
    const ext = file.name.split('.').pop()?.toLowerCase() ?? ''
    if (!AVATAR_EXTENSIONS.includes(ext) || file.size > MAX_AVATAR_BYTES) {
      setError('Choisissez une image JPEG, PNG ou WebP de 20 Mo au plus.')
      return
    }
    setBusy(true)
    setError(null)
    try {
      onSaved(await changeAvatar(file))
    } catch (e) {
      const err = toApiError(e)
      if (err.kind === 'unauthenticated') return onSessionLost()
      setError(
        err.kind === 'validation'
          ? 'Choisissez une image JPEG, PNG ou WebP de 20 Mo au plus.'
          : 'Vérifiez votre connexion, puis choisissez de nouveau votre photo.',
      )
    } finally {
      setBusy(false)
      if (input.current) input.current.value = ''
    }
  }

  return (
    <Dialog title="Modifier la photo de profil" onClose={busy ? () => undefined : onClose}>
      <div className={s.avatarDialog}>
        <Avatar profile={profile} size={84} />
        <div>
          <h3>Photo facultative</h3>
          <p>Choisissez une image JPG ou PNG depuis votre appareil.</p>
        </div>
        <button
          type="button"
          className={s.pick}
          onClick={() => input.current?.click()}
          disabled={busy}
          aria-busy={busy || undefined}
          data-autofocus
        >
          {busy ? 'Envoi de la photo…' : 'Choisir une photo'}
        </button>
        <input
          ref={input}
          type="file"
          accept={AVATAR_ACCEPT}
          className={s.srOnly}
          tabIndex={-1}
          aria-hidden="true"
          onChange={(e) => void pick(e.target.files?.[0])}
        />
        {error && (
          <p className={s.pickError} role="alert">
            {error}
          </p>
        )}
      </div>
      <div className={s.avatarFoot}>
        <button
          type="button"
          className={`${s.button} ${s.secondary}`}
          onClick={onClose}
          disabled={busy}
        >
          Annuler
        </button>
      </div>
    </Dialog>
  )
}
