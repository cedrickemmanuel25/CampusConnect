import { useEffect, useRef, useState, type ChangeEvent, type FormEvent } from 'react'
import { useLocation, useNavigate, useSearchParams } from 'react-router'
import envelope from '@/assets/illustrations/acc-04-enveloppe-recuperation.svg'
import seal from '@/assets/illustrations/acc-03-sceau-securite.svg'
import interrupted from '@/assets/illustrations/acc-06-controle-interrompu.svg'
import { authRoutes } from '@/components/navigation/authRoutes'
import {
  accountName,
  activateInvitation,
  me,
  previewInvitation,
  register,
  splitFullName,
  type Account,
  type InvitationPreview,
} from '@/services/api/auth'
import {
  listMyRequests,
  searchInstitutions,
  sendVerificationEmail,
  submitMembershipRequest,
  uploadEvidence,
  verifyEmail,
  type InstitutionOption,
  type UploadedFile,
} from '@/services/api/membership'
import {
  clearPendingInvitation,
  getPendingInvitation,
  parseInvitation,
  setPendingInvitation,
} from '@/services/auth/invitation'
import { setReturnTo } from '@/services/auth/returnTo'
import { toApiError } from '@/services/http/client'
import { NewPasswordForm, type PasswordFeedback } from '../NewPasswordForm'
import { AuthCard, BackLink, PrimaryButton, TextAction } from '../ui'
import { JoinField, JoinShell, JoinStatus } from './JoinShell'
import styles from './JoinPage.module.css'

type View =
  | 'loading'
  | 'loadError'
  | 'identity'
  | 'emailWait'
  | 'emailFailed'
  | 'emailResent'
  | 'emailConfirmed'
  | 'confirmFailed'
  | 'institution'
  | 'proof'
  | 'review'
  | 'duplicate'
  | 'submitted'
  | 'invitationInfo'
  | 'invitationValid'
  | 'invitationExpired'
  | 'invitationReview'
  | 'password'

type SendError = 'send' | 'offline' | null

/** Types acceptés par le serveur (config campus.files.mimes) ; 20 Mio au plus. */
const ACCEPTED = '.pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.pptx'
const MAX_BYTES = 20 * 1024 * 1024
const OFFLINE_MESSAGE = 'Connexion indisponible. Vos informations restent affichées.'
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

/**
 * ACC-07 · Demande de rattachement étudiant (F-AUTH-01), Web — Figma 86:7402 et états 86:7461.
 *
 * Parcours en 4 étapes : identité (réutilisée si un compte est connecté ; sinon, option C du porteur du
 * 2026-12-08, KNOWN_ISSUES §G1 : nom et adresse saisis, compte créé et lien d'activation envoyé, le lien
 * ouvrant ACC-05), établissement et matricule, justificatif seulement s'il est exigé, récapitulatif puis
 * transmission → ACC-08. Invitation nominative (/invitation) : acceptée dans le même parcours ; sans
 * compte, identité puis ACC-05 créent le compte et acceptent l'invitation. Lien /confirmer-email :
 * confirmation d'une adresse modifiée par un compte existant.
 */
export function JoinPage({ mode = 'join' }: { mode?: 'join' | 'invitation' | 'confirm' }) {
  const navigate = useNavigate()
  const location = useLocation()
  const [params] = useSearchParams()
  /** Retour du lien d'activation (ActivationPage) : l'adresse vient d'être confirmée. */
  const confirmed = (location.state as { confirmed?: boolean } | null)?.confirmed === true
  const [view, setView] = useState<View>('loading')
  const [account, setAccount] = useState<Account | null>(null)
  const [busy, setBusy] = useState(false)
  const [identityMessage, setIdentityMessage] = useState<string | null>(null)
  /** Personne non connectée : identité saisie (option C). */
  const [guest, setGuest] = useState(false)
  const [guestName, setGuestName] = useState('')
  const [guestEmail, setGuestEmail] = useState('')
  const [nameTouched, setNameTouched] = useState(false)
  const [emailTouched, setEmailTouched] = useState(false)
  const [serverEmailInvalid, setServerEmailInvalid] = useState(false)
  const [passwordFeedback, setPasswordFeedback] = useState<PasswordFeedback>(null)

  const [query, setQuery] = useState('')
  const [results, setResults] = useState<InstitutionOption[] | null>(null)
  const [searchMessage, setSearchMessage] = useState<string | null>(null)
  const [institution, setInstitution] = useState<InstitutionOption | null>(null)
  const [institutionMessage, setInstitutionMessage] = useState<string | null>(null)
  const [matricule, setMatricule] = useState('')
  const [matriculeMessage, setMatriculeMessage] = useState<string | null>(null)
  const searchInput = useRef<HTMLInputElement>(null)
  const searchSeq = useRef(0)

  const [evidence, setEvidence] = useState<UploadedFile | null>(null)
  const [proofRejected, setProofRejected] = useState(false)
  const fileInput = useRef<HTMLInputElement>(null)

  const [sendError, setSendError] = useState<SendError>(null)
  const [requestId, setRequestId] = useState<number | null>(null)
  const [invitation, setInvitation] = useState<InvitationPreview | null>(null)
  const [reload, setReload] = useState(0)

  useEffect(() => {
    document.title = 'Rattachement · CAMPUS CONNECT'
  }, [])

  // Chargement : lien de confirmation (public), sinon compte connecté obligatoire.
  useEffect(() => {
    let active = true
    async function start() {
      if (mode === 'confirm') {
        const token = params.get('token') ?? ''
        try {
          if (!token) throw new Error('missing token')
          await verifyEmail(token)
          if (active) setView('emailConfirmed')
        } catch {
          if (active) setView('confirmFailed')
        }
        return
      }
      if (mode === 'invitation') {
        const fromLink = parseInvitation(params)
        if (fromLink) {
          setPendingInvitation(fromLink)
          // Le jeton ne reste pas dans la barre d'adresse ni dans l'historique.
          navigate(authRoutes.invitation, { replace: true })
          return
        }
      }
      let current: Account | null = null
      try {
        current = (await me()).account
      } catch (error) {
        if (!active) return
        if (toApiError(error).kind !== 'unauthenticated') {
          setView('loadError')
          return
        }
      }
      if (!active) return
      try {
        setAccount(current)
        if (mode === 'invitation') {
          const pendingLink = getPendingInvitation()
          if (!pendingLink) {
            setView('invitationInfo')
            return
          }
          let preview: InvitationPreview
          try {
            preview = await previewInvitation(pendingLink)
          } catch (error) {
            if (!active) return
            if (toApiError(error).code === 'INVITATION_INVALID') {
              clearPendingInvitation()
              setView('invitationExpired')
            } else setView('loadError')
            return
          }
          if (!active) return
          setInvitation(preview)
          if (current) {
            setView('invitationValid')
          } else if (preview.account_exists) {
            // Compte existant : connexion, puis retour ici (le jeton reste en mémoire de l'onglet).
            setReturnTo(authRoutes.invitation)
            navigate(authRoutes.login, { replace: true, state: { notice: 'join' } })
          } else {
            setGuest(true)
            setGuestEmail(preview.email)
            setView('identity')
          }
          return
        }
        if (!current) {
          setGuest(true)
          setView('identity')
          return
        }
        if (confirmed && current.email_verified) {
          setView('emailConfirmed')
          return
        }
        const requests = await listMyRequests().catch(() => [])
        if (!active) return
        const pending = requests.find((item) => item.status === 'pending')
        if (pending) {
          navigate(authRoutes.joinTracking(pending.request_id), { replace: true })
          return
        }
        setView('identity')
      } catch {
        if (active) setView('loadError')
      }
    }
    void start()
    return () => {
      active = false
    }
  }, [mode, params, navigate, reload, confirmed])

  // Recherche d'établissement (au moins 2 caractères, 300 ms après la frappe).
  useEffect(() => {
    if (view !== 'institution' || institution) return
    const term = query.trim()
    if (term.length < 2) return
    const seq = ++searchSeq.current
    const timer = window.setTimeout(() => {
      searchInstitutions(term)
        .then((items) => {
          if (seq !== searchSeq.current) return
          setResults(items)
          setSearchMessage(null)
        })
        .catch((error) => {
          if (seq !== searchSeq.current) return
          setResults(null)
          setSearchMessage(
            toApiError(error).kind === 'network' ? OFFLINE_MESSAGE : toApiError(error).message,
          )
        })
    }, 300)
    return () => window.clearTimeout(timer)
  }, [query, institution, view])

  const name = account ? accountName(account) : guestName.trim()
  const email = account?.email ?? guestEmail.trim()
  const go = (next: View) => {
    setSendError(null)
    setView(next)
  }

  function onQueryChange(event: ChangeEvent<HTMLInputElement>) {
    const value = event.target.value
    setQuery(value)
    setInstitution(null)
    setInstitutionMessage(null)
    if (value.trim().length < 2) {
      searchSeq.current++
      setResults(null)
      setSearchMessage(null)
    }
  }

  function choose(option: InstitutionOption) {
    searchSeq.current++
    setInstitution(option)
    setQuery(option.name)
    setResults(null)
    setInstitutionMessage(null)
    if (!option.evidence_required) setEvidence(null)
  }

  function resetSearch() {
    searchSeq.current++
    setQuery('')
    setResults(null)
    setSearchMessage(null)
    setInstitution(null)
    searchInput.current?.focus()
  }

  // Identité saisie sans compte. Maquettes identity-error (86:7523) : l'adresse est signalée dès la
  // saisie (après « @ » ou en quittant le champ) et le bouton reste inactif tant que la saisie est incomplète.
  const guestParts = splitFullName(guestName)
  const guestEmailOk = EMAIL_PATTERN.test(guestEmail.trim())
  const guestReady = guestParts !== null && guestEmailOk
  const emailInvalid =
    serverEmailInvalid ||
    (guestEmail.trim() !== '' && !guestEmailOk && (emailTouched || guestEmail.includes('@')))
  const nameMessage =
    nameTouched && guestName.trim() !== '' && !guestParts
      ? 'Renseignez votre nom et votre prénom.'
      : null

  function guestIdentity() {
    return guestParts && guestEmailOk ? { ...guestParts, email: guestEmail.trim() } : null
  }

  async function confirmAddress() {
    if (busy) return
    const identity = guest ? guestIdentity() : null
    if (guest && !identity) return
    setBusy(true)
    setIdentityMessage(null)
    try {
      if (identity) await register(identity)
      else await sendVerificationEmail()
      go('emailWait')
    } catch (error) {
      const err = toApiError(error)
      if (err.fields?.email) setServerEmailInvalid(true)
      else setIdentityMessage(err.kind === 'network' ? OFFLINE_MESSAGE : err.message)
    } finally {
      setBusy(false)
    }
  }

  async function checkAddress() {
    if (busy) return
    setBusy(true)
    try {
      const { account: current } = await me()
      setAccount(current)
      if (current.email_verified) setGuest(false)
      go(current.email_verified ? 'emailConfirmed' : 'emailFailed')
    } catch {
      go('emailFailed')
    } finally {
      setBusy(false)
    }
  }

  async function resend() {
    if (busy) return
    setBusy(true)
    try {
      const identity = guest ? splitFullName(guestName) : null
      if (guest && identity) await register({ ...identity, email: guestEmail.trim() })
      else await sendVerificationEmail()
      go('emailResent')
    } catch {
      go('emailFailed')
    } finally {
      setBusy(false)
    }
  }

  function continueFromInstitution(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!institution) return
    if (!matricule.trim()) {
      setMatriculeMessage('Le matricule est obligatoire.')
      return
    }
    go(institution.evidence_required ? 'proof' : 'review')
  }

  async function onFile(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    if (file.size > MAX_BYTES) {
      setEvidence(null)
      setProofRejected(true)
      return
    }
    setBusy(true)
    setProofRejected(false)
    try {
      setEvidence(await uploadEvidence(file))
    } catch {
      setEvidence(null)
      setProofRejected(true)
    } finally {
      setBusy(false)
    }
  }

  async function submit() {
    if (busy || !institution || !account) return
    setBusy(true)
    setSendError(null)
    try {
      const result = await submitMembershipRequest({
        institutionId: institution.institution_id,
        email: account.email,
        matricule: matricule.trim(),
        evidenceFileId: evidence?.file_id,
      })
      setRequestId(result.request_id)
      setView('submitted')
    } catch (error) {
      const err = toApiError(error)
      switch (err.code) {
        case 'REQUEST_PENDING':
        case 'MATRICULE_ALREADY_LINKED':
        case 'ALREADY_MEMBER':
        case 'MEMBERSHIP_SUSPENDED':
          setView('duplicate')
          break
        case 'EMAIL_NOT_VERIFIED':
          setAccount({ ...account, email_verified: false })
          setView('identity')
          break
        case 'STUDENT_NOT_FOUND':
          setMatriculeMessage(err.message)
          setView('institution')
          break
        case 'INSTITUTION_UNAVAILABLE':
          setInstitutionMessage(err.message)
          setView('institution')
          break
        case 'FILE_NOT_FOUND':
          setEvidence(null)
          setProofRejected(true)
          setView('proof')
          break
        default:
          setSendError(err.kind === 'network' ? 'offline' : 'send')
      }
    } finally {
      setBusy(false)
    }
  }

  async function acceptInvitation() {
    const link = getPendingInvitation()
    if (busy || !link || !account) return
    setBusy(true)
    setSendError(null)
    try {
      await submitMembershipRequest({
        institutionId: link.institutionId,
        email: account.email,
        invitationToken: link.token,
      })
      clearPendingInvitation()
      navigate(authRoutes.spaces, { replace: true })
    } catch (error) {
      const err = toApiError(error)
      if (err.code === 'INVITATION_INVALID' || err.code === 'EMAIL_MISMATCH') {
        clearPendingInvitation()
        setView('invitationExpired')
      } else if (err.code === 'MEMBERSHIP_SUSPENDED') {
        clearPendingInvitation()
        setView('duplicate')
      } else {
        setSendError(err.kind === 'network' ? 'offline' : 'send')
      }
    } finally {
      setBusy(false)
    }
  }

  /** Invité sans compte : compte créé, invitation acceptée et session ouverte (ACC-05 validé). */
  async function activateFromInvitation(password: string) {
    const link = getPendingInvitation()
    const parts = splitFullName(guestName)
    if (busy || !link || !parts) return
    setBusy(true)
    setPasswordFeedback(null)
    try {
      await activateInvitation({ ...link, ...parts, password })
      clearPendingInvitation()
      navigate(authRoutes.spaces, { replace: true })
    } catch (error) {
      const err = toApiError(error)
      if (err.code === 'INVITATION_INVALID' || err.code === 'INSTITUTION_UNAVAILABLE') {
        clearPendingInvitation()
        setView('invitationExpired')
      } else if (err.code === 'ACCOUNT_EXISTS') {
        setReturnTo(authRoutes.invitation)
        navigate(authRoutes.login, { replace: true, state: { notice: 'join' } })
      } else {
        setPasswordFeedback(err.kind === 'network' ? 'offline' : 'error')
      }
      setBusy(false)
    }
  }

  const back = (label: string, to: View) => <TextAction onClick={() => go(to)}>{label}</TextAction>

  switch (view) {
    case 'loading':
      return (
        <JoinShell title="Rattachement" actions={null}>
          <p className={styles.loading} role="status">
            Chargement…
          </p>
        </JoinShell>
      )

    case 'loadError':
      return (
        <JoinShell
          title="Connexion indisponible"
          actions={
            <PrimaryButton type="button" onClick={() => setReload((n) => n + 1)}>
              Réessayer
            </PrimaryButton>
          }
        >
          <JoinStatus
            visual={interrupted}
            width={240}
            height={165}
            heading="Connexion indisponible"
          >
            Vérifiez votre connexion Internet, puis réessayez.
          </JoinStatus>
        </JoinShell>
      )

    case 'identity': {
      const verified = account?.email_verified ?? false
      // Invitation sans compte : adresse fixée par le lien, l'acceptation suit (pas de lien de confirmation).
      const fromInvitation = guest && mode === 'invitation'
      const title = verified
        ? 'Identité du compte existant'
        : emailInvalid
          ? 'Adresse à corriger'
          : guest && guestReady
            ? 'Coordonnées renseignées'
            : 'Identité et contact'
      return (
        <JoinShell
          key="identity"
          step={1}
          title={title}
          intro={
            verified
              ? 'Votre identité déjà confirmée est réutilisée.'
              : 'Commencez par vos coordonnées personnelles.'
          }
          actions={
            <>
              {verified ? (
                <PrimaryButton type="button" onClick={() => go('institution')}>
                  Continuer
                </PrimaryButton>
              ) : fromInvitation ? (
                <PrimaryButton
                  type="button"
                  disabled={!guestReady}
                  onClick={() => go('invitationValid')}
                >
                  Continuer
                </PrimaryButton>
              ) : (
                <PrimaryButton
                  type="button"
                  busy={busy}
                  disabled={busy || (guest && !guestReady)}
                  onClick={confirmAddress}
                >
                  Confirmer mon adresse
                </PrimaryButton>
              )}
              {fromInvitation ? null : back('J’ai reçu une invitation', 'invitationInfo')}
            </>
          }
        >
          {guest ? (
            <>
              <JoinField
                id="rattachement-nom"
                label="Nom et prénom *"
                placeholder="Votre nom et prénom"
                autoComplete="name"
                value={guestName}
                onChange={(event) => {
                  setGuestName(event.target.value)
                  setNameTouched(false)
                }}
                onBlur={() => setNameTouched(true)}
                aria-invalid={nameMessage ? true : undefined}
                message={nameMessage ?? undefined}
              />
              <JoinField
                id="rattachement-email"
                label="Adresse e-mail *"
                type="email"
                placeholder="Votre adresse e-mail"
                autoComplete="email"
                value={guestEmail}
                readOnly={fromInvitation}
                onChange={(event) => {
                  setGuestEmail(event.target.value)
                  setEmailTouched(false)
                  setServerEmailInvalid(false)
                  setIdentityMessage(null)
                }}
                onBlur={() => setEmailTouched(true)}
                aria-invalid={emailInvalid ? true : undefined}
                message={
                  emailInvalid
                    ? 'Renseignez une adresse e-mail valide.'
                    : (identityMessage ?? undefined)
                }
              />
            </>
          ) : (
            <>
              <JoinField id="rattachement-nom" label="Nom et prénom *" value={name} readOnly />
              <JoinField
                id="rattachement-email"
                label="Adresse e-mail *"
                type="email"
                value={email}
                readOnly
                message={identityMessage ?? undefined}
              />
            </>
          )}
        </JoinShell>
      )
    }

    case 'emailWait':
    case 'emailFailed':
    case 'emailResent':
      return (
        <JoinShell
          key="email"
          step={1}
          title={view === 'emailFailed' ? 'Adresse non confirmée' : 'Confirmez votre e-mail'}
          actions={
            <>
              <PrimaryButton type="button" busy={busy} disabled={busy} onClick={checkAddress}>
                J’ai confirmé mon adresse
              </PrimaryButton>
              {view === 'emailResent' ? (
                <TextAction tone="muted" disabled>
                  Demande de renvoi prise en compte
                </TextAction>
              ) : (
                <TextAction onClick={resend} disabled={busy}>
                  Renvoyer le lien
                </TextAction>
              )}
            </>
          }
        >
          <JoinStatus
            visual={envelope}
            heading={
              view === 'emailResent'
                ? 'Nouveau lien demandé'
                : 'Consultez votre boîte de réception.'
            }
          >
            {view === 'emailWait'
              ? `Un lien de confirmation est demandé pour ${email}. Ouvrez-le, puis revenez ici.`
              : view === 'emailFailed'
                ? 'L’adresse n’est pas encore confirmée. Ouvrez le lien reçu et réessayez.'
                : 'Consultez votre boîte de réception. Ouvrez le nouveau lien, puis revenez ici pour confirmer votre adresse.'}
          </JoinStatus>
        </JoinShell>
      )

    case 'emailConfirmed':
      return (
        <JoinShell
          key="confirmed"
          step={1}
          title="Adresse confirmée"
          actions={
            <PrimaryButton
              type="button"
              onClick={() => (mode === 'confirm' ? navigate(authRoutes.join) : go('institution'))}
            >
              Continuer
            </PrimaryButton>
          }
        >
          <JoinStatus visual={seal} heading="Adresse e-mail confirmée">
            Vous pouvez maintenant identifier votre établissement.
          </JoinStatus>
        </JoinShell>
      )

    case 'confirmFailed':
      return (
        <JoinShell
          key="confirm-failed"
          step={1}
          title="Adresse non confirmée"
          actions={
            <PrimaryButton type="button" onClick={() => navigate(authRoutes.join)}>
              Continuer
            </PrimaryButton>
          }
        >
          <JoinStatus visual={envelope} heading="Consultez votre boîte de réception.">
            L’adresse n’est pas encore confirmée. Ouvrez le lien reçu et réessayez.
          </JoinStatus>
        </JoinShell>
      )

    case 'institution': {
      const searching = !institution && (results !== null || searchMessage !== null)
      const empty = results !== null && results.length === 0
      return (
        <form onSubmit={continueFromInstitution} className={styles.form} noValidate>
          <JoinShell
            key="institution"
            step={2}
            title={
              empty
                ? 'Aucun résultat'
                : results?.length
                  ? 'Recherche d’établissement'
                  : 'Votre établissement'
            }
            intro="Sélectionnez votre établissement actif."
            actions={
              <>
                {searching ? (
                  // Pendant la recherche, la maquette retire le bouton sans déplacer le lien.
                  <span className={styles.buttonSpace} aria-hidden="true" />
                ) : (
                  <PrimaryButton disabled={!institution || !matricule.trim()}>
                    Continuer
                  </PrimaryButton>
                )}
                {back('Retour à l’identité', 'identity')}
              </>
            }
          >
            <JoinField
              ref={searchInput}
              id="rattachement-etablissement"
              label="Établissement *"
              placeholder="Rechercher un établissement"
              autoComplete="off"
              value={query}
              onChange={onQueryChange}
              aria-invalid={institutionMessage ? true : undefined}
              message={
                institutionMessage ??
                searchMessage ??
                (empty ? 'Aucun établissement trouvé. Modifiez votre recherche.' : undefined)
              }
              messageTone={institutionMessage || searchMessage ? 'danger' : 'warning'}
            />
            {results?.length ? (
              <ul className={styles.results} aria-label="Établissements trouvés">
                {results.map((option) => (
                  <li key={option.institution_id}>
                    <button type="button" className={styles.result} onClick={() => choose(option)}>
                      <span className={styles.resultName}>{option.name}</span>
                      <span className={styles.resultStatus}>Établissement actif</span>
                    </button>
                  </li>
                ))}
              </ul>
            ) : null}
            {searching ? (
              <TextAction className={styles.searchReset} onClick={resetSearch}>
                Modifier la recherche
              </TextAction>
            ) : (
              <JoinField
                id="rattachement-matricule"
                label="Matricule local *"
                placeholder="Votre matricule"
                autoComplete="off"
                disabled={!institution}
                value={matricule}
                onChange={(event) => {
                  setMatricule(event.target.value)
                  setMatriculeMessage(null)
                }}
                onBlur={() => {
                  if (institution && !matricule.trim())
                    setMatriculeMessage('Le matricule est obligatoire.')
                }}
                aria-invalid={matriculeMessage ? true : undefined}
                message={matriculeMessage ?? undefined}
              />
            )}
          </JoinShell>
        </form>
      )
    }

    case 'proof': {
      const extension = evidence?.original_name.split('.').pop()?.toUpperCase()
      return (
        <JoinShell
          key="proof"
          step={3}
          title={evidence ? 'Pièce jointe' : proofRejected ? 'Pièce rejetée' : 'Votre justificatif'}
          intro="La scolarité demande un justificatif pour contrôler votre rattachement."
          actions={
            <>
              <PrimaryButton
                type="button"
                disabled={!evidence || busy}
                onClick={() => go('review')}
              >
                Continuer
              </PrimaryButton>
              {back('Retour à l’établissement', 'institution')}
            </>
          }
        >
          <input
            ref={fileInput}
            id="rattachement-piece"
            type="file"
            accept={ACCEPTED}
            className={styles.fileInput}
            onChange={onFile}
          />
          <label
            htmlFor="rattachement-piece"
            className={styles.dropzone}
            aria-busy={busy || undefined}
            aria-describedby={proofRejected ? 'rattachement-piece-message' : undefined}
          >
            <span className={styles.dropSymbol} aria-hidden="true">
              {evidence ? extension : '+'}
            </span>
            <span className={styles.dropTitle}>
              {evidence ? evidence.original_name : 'Ajouter un justificatif'}
            </span>
            <span className={styles.dropText}>
              {evidence ? 'Pièce sélectionnée' : 'Choisir une pièce autorisée'}
            </span>
          </label>
          {evidence ? (
            <TextAction className={styles.replace} onClick={() => fileInput.current?.click()}>
              Retirer ou remplacer la pièce
            </TextAction>
          ) : null}
          {proofRejected ? (
            <p id="rattachement-piece-message" className={styles.error} role="alert">
              Pièce non acceptée. Choisissez un fichier autorisé.
            </p>
          ) : null}
        </JoinShell>
      )
    }

    case 'review':
    case 'invitationReview': {
      const isInvitation = view === 'invitationReview'
      const link = getPendingInvitation()
      const title = isInvitation
        ? busy
          ? 'Acceptation en cours'
          : 'Vérifiez votre invitation'
        : busy
          ? 'Envoi en cours'
          : sendError === 'offline'
            ? 'Connexion indisponible'
            : sendError === 'send'
              ? 'Échec de l’envoi'
              : 'Vérifiez votre demande'
      const editable = !busy && !isInvitation
      const rows = [
        { label: 'Identité', value: `${name} · ${email}`, edit: 'identity' as View },
        {
          label: 'Établissement et matricule',
          value: isInvitation
            ? (invitation?.institution.name ?? 'Établissement de l’invitation')
            : `${institution?.name ?? ''} · ${matricule.trim()}`,
          edit: 'institution' as View,
        },
        ...(isInvitation
          ? [{ label: 'Justificatif', value: 'Invitation nominative', edit: null }]
          : evidence
            ? [{ label: 'Justificatif', value: evidence.original_name, edit: 'proof' as View }]
            : []),
      ]
      return (
        <JoinShell
          key={view}
          step={4}
          title={title}
          intro="Vérifiez vos informations avant transmission."
          actions={
            <>
              <PrimaryButton
                type="button"
                busy={busy}
                disabled={busy || (isInvitation && !link)}
                onClick={isInvitation ? acceptInvitation : submit}
              >
                {busy
                  ? 'Transmission en cours…'
                  : sendError
                    ? 'Réessayer'
                    : isInvitation
                      ? 'Accepter l’invitation'
                      : 'Soumettre ma demande'}
              </PrimaryButton>
              {busy
                ? null
                : back(
                    'Retour à l’étape précédente',
                    isInvitation ? 'invitationValid' : evidence ? 'proof' : 'institution',
                  )}
            </>
          }
        >
          <ul className={styles.summary}>
            {rows.map((row) => (
              <li key={row.label} className={styles.summaryRow}>
                <span className={styles.summaryLabel}>{row.label}</span>
                <span className={styles.summaryValue}>{row.value}</span>
                {editable && row.edit ? (
                  <button
                    type="button"
                    className={styles.summaryEdit}
                    onClick={() => go(row.edit as View)}
                    aria-label={`Modifier : ${row.label}`}
                  >
                    Modifier
                  </button>
                ) : null}
              </li>
            ))}
          </ul>
          {sendError ? (
            <p className={styles.error} role="alert">
              {sendError === 'offline'
                ? OFFLINE_MESSAGE
                : isInvitation
                  ? 'Impossible de transmettre. Réessayez sans ressaisir.'
                  : 'Envoi impossible. Réessayez sans ressaisir le dossier.'}
            </p>
          ) : (
            <p className={styles.info}>Aucun accès scolaire avant l’approbation.</p>
          )}
        </JoinShell>
      )
    }

    case 'duplicate':
      return (
        <JoinShell
          key="duplicate"
          step={4}
          title="Demande à examiner"
          actions={
            <PrimaryButton type="button" onClick={() => navigate(authRoutes.login)}>
              Retour à la connexion
            </PrimaryButton>
          }
        >
          <JoinStatus visual={seal} large heading="La scolarité doit examiner votre demande">
            La situation nécessite un contrôle par la scolarité. Aucune donnée d’un autre dossier ne
            peut être affichée.
          </JoinStatus>
        </JoinShell>
      )

    case 'submitted':
      return (
        <JoinShell
          key="submitted"
          step={4}
          title="Demande transmise"
          actions={
            <PrimaryButton
              type="button"
              onClick={() => requestId && navigate(authRoutes.joinTracking(requestId))}
            >
              Suivre ma demande
            </PrimaryButton>
          }
        >
          <JoinStatus visual={envelope} large heading="Votre dossier est transmis">
            Votre demande doit être examinée par la scolarité. Vos droits étudiants ne sont pas
            encore actifs.
          </JoinStatus>
        </JoinShell>
      )

    case 'invitationInfo':
    case 'invitationExpired':
      return (
        <JoinShell
          key={view}
          step={1}
          title={view === 'invitationInfo' ? 'Invitation nominative' : 'Invitation expirée'}
          actions={
            <PrimaryButton
              type="button"
              onClick={() => (mode === 'invitation' ? navigate(authRoutes.join) : go('identity'))}
            >
              Revenir au formulaire
            </PrimaryButton>
          }
        >
          {view === 'invitationInfo' ? (
            <JoinStatus visual={envelope} heading="Ouvrez votre lien nominatif reçu.">
              Le lien est lié à votre identité et à votre établissement.
            </JoinStatus>
          ) : (
            <JoinStatus visual={envelope} heading="Demandez une nouvelle invitation">
              Cette invitation n’est plus valable. Contactez votre scolarité pour sa réémission.
            </JoinStatus>
          )}
        </JoinShell>
      )

    case 'invitationValid':
      return (
        <JoinShell
          key="invitation"
          step={2}
          title="Invitation valide"
          intro="Lien et identité confirmés. Vérifiez votre établissement."
          actions={
            <>
              <PrimaryButton
                type="button"
                onClick={() => go(guest ? 'password' : 'invitationReview')}
              >
                Continuer
              </PrimaryButton>
              <TextAction onClick={() => navigate(authRoutes.login)}>
                Retour à la connexion
              </TextAction>
            </>
          }
        >
          <div className={styles.invitation}>
            <p className={styles.invitationMarker}>Invitation nominative</p>
            <p className={styles.invitationName}>{name}</p>
            {invitation ? (
              <p className={styles.invitationPlace}>{invitation.institution.name}</p>
            ) : null}
            <p className={styles.invitationDetail}>{email}</p>
          </div>
        </JoinShell>
      )

    case 'password':
      // ACC-05 « Nouveau mot de passe » (option C) : dernier écran avant la création du compte invité.
      return (
        <AuthCard>
          <BackLink onClick={() => go('invitationValid')}>Retour à l’étape précédente</BackLink>
          <NewPasswordForm
            busy={busy}
            feedback={passwordFeedback}
            onSubmit={activateFromInvitation}
          />
        </AuthCard>
      )
  }
}
