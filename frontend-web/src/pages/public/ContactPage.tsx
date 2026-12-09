import { useRef, useState, type FormEvent } from 'react'
import apprendre from '@/assets/public/photos/living-campus-apprendre.jpg'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { Button, ButtonLink } from '@/components/ui/Button'
import { Container } from '@/components/ui/Container'
import { ensureCsrfCookie } from '@/services/http/client'
import { sendContactRequest, type ContactRequestType } from '@/services/api/publicSite'
import { Link } from 'react-router'
import styles from './ContactPage.module.css'

/**
 * Types de demande de la maquette (« TYPE|0…2 ») et type de l'API associé
 * (`demo | partnership | information | other`). Correspondance à valider : KNOWN_ISSUES E10.
 */
const TYPES: { label: string; api: ContactRequestType }[] = [
  { label: 'Établissement', api: 'demo' },
  { label: 'Entreprise', api: 'partnership' },
  { label: 'Autre', api: 'information' },
]

type Values = {
  name: string
  email: string
  organisation: string
  function: string
  type: number | null
  message: string
}
type Errors = Partial<Record<'name' | 'email' | 'request', string>>
type Step = 'form' | 'review' | 'sending' | 'sent'
type Alert = 'network' | 'rate-limited' | null

const EMPTY: Values = {
  name: '',
  email: '',
  organisation: '',
  function: '',
  type: null,
  message: '',
}
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

const MESSAGES = {
  name: 'Veuillez renseigner votre nom.',
  email: 'Veuillez saisir une adresse e-mail valide.',
  request: 'Veuillez choisir un type et renseigner votre message.',
}

function validate(v: Values): Errors {
  const errors: Errors = {}
  if (!v.name.trim()) errors.name = MESSAGES.name
  if (!EMAIL.test(v.email.trim())) errors.email = MESSAGES.email
  if (v.type === null || !v.message.trim()) errors.request = MESSAGES.request
  return errors
}

type ApiErrorResponse = {
  status?: number
  data?: { error?: { fields?: Record<string, string[]> } }
}

function newKey(): string {
  return `pub04-${crypto.randomUUID()}`
}

/**
 * PUB-04 — Contact et démonstration (Web/Public/PUB-04/Desktop 54886:16300, Tablette 54886:16357,
 * Mobile Web 54886:16406). « Formulaire interactif » : Initial, Saisi, Erreur champs, Résumé, Envoi,
 * Confirmation, Erreur réseau, Limite atteinte. Envoi : POST /public/contact-requests (clé d'idempotence).
 */
export function ContactPage() {
  const [values, setValues] = useState<Values>(EMPTY)
  const [errors, setErrors] = useState<Errors>({})
  const [step, setStep] = useState<Step>('form')
  const [alert, setAlert] = useState<Alert>(null)
  const [reference, setReference] = useState('')
  const key = useRef(newKey())
  const section = useRef<HTMLElement>(null)

  function update<K extends keyof Values>(field: K, value: Values[K]) {
    setValues((v) => ({ ...v, [field]: value }))
  }

  function show(next: Step) {
    setStep(next)
    section.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }

  function onReview(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const found = validate(values)
    setErrors(found)
    setAlert(null)
    if (Object.keys(found).length > 0) {
      const form = event.currentTarget
      // Après le rendu des erreurs : focus sur le premier champ invalide.
      requestAnimationFrame(() => form.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus())
      return
    }
    // Nouvelle demande vérifiée : nouvelle clé (une seule demande par clé côté API).
    key.current = newKey()
    show('review')
  }

  async function send() {
    if (values.type === null) return
    setAlert(null)
    show('sending')
    try {
      await ensureCsrfCookie()
      const ref = await sendContactRequest(
        {
          name: values.name.trim(),
          email: values.email.trim(),
          type: TYPES[values.type].api,
          organisation: values.organisation.trim() || undefined,
          function: values.function.trim() || undefined,
          message: values.message.trim(),
        },
        key.current,
      )
      setReference(ref)
      show('sent')
    } catch (error) {
      const response = (error as { response?: ApiErrorResponse }).response
      const status = response?.status
      if (status === 429) {
        setAlert('rate-limited')
      } else if (status === 422) {
        // Format d'erreur de l'API : { error: { code, message, fields } }.
        const fields = response?.data?.error?.fields ?? {}
        setErrors({
          name: fields.name ? MESSAGES.name : undefined,
          email: fields.email ? MESSAGES.email : undefined,
          request: fields.type || fields.message ? MESSAGES.request : undefined,
        })
        setAlert(null)
      } else {
        setAlert('network')
      }
      show('form')
    }
  }

  return (
    <>
      {/* Introduction éditoriale */}
      <section className={styles.intro} aria-labelledby="pub04-titre">
        <Container className={styles.introGrid}>
          <div className={styles.introText}>
            <span className={styles.accent} aria-hidden="true" />
            <h1 id="pub04-titre" className={styles.title}>
              Construisons la suite, ensemble.
            </h1>
            <p className={styles.lead}>
              Une démonstration, une question ou un projet de partenariat ? Échangeons.
            </p>
          </div>
          <img className={styles.introPhoto} src={apprendre} alt="" />
        </Container>
      </section>

      {/* Formulaire interactif */}
      <section
        ref={section}
        id="formulaire"
        className={styles.formSection}
        aria-labelledby="formulaire-titre"
      >
        <Container>
          <div key={step} className={styles.stage}>
            {step === 'form' && (
              <form className={styles.form} noValidate onSubmit={onReview}>
                <h2 id="formulaire-titre" className={styles.formTitle}>
                  Parlons de votre projet.
                </h2>
                <p className={styles.formIntro}>
                  Renseignez vos coordonnées et dites-nous comment nous pouvons vous accompagner.
                </p>
                <div className={styles.columns}>
                  <fieldset className={styles.group}>
                    <legend className={styles.groupTitle}>Vos coordonnées</legend>
                    <Field
                      id="contact-nom"
                      label="Nom complet *"
                      placeholder="Votre nom"
                      autoComplete="name"
                      value={values.name}
                      error={errors.name}
                      onChange={(v) => update('name', v)}
                    />
                    <Field
                      id="contact-email"
                      label="Adresse e-mail *"
                      placeholder="vous@exemple.com"
                      type="email"
                      autoComplete="email"
                      value={values.email}
                      error={errors.email}
                      onChange={(v) => update('email', v)}
                    />
                    <Field
                      id="contact-organisation"
                      label="Organisation (facultatif)"
                      placeholder="Nom de votre organisation"
                      autoComplete="organization"
                      value={values.organisation}
                      onChange={(v) => update('organisation', v)}
                    />
                    <Field
                      id="contact-fonction"
                      label="Fonction (facultatif)"
                      placeholder="Votre fonction"
                      autoComplete="organization-title"
                      value={values.function}
                      onChange={(v) => update('function', v)}
                    />
                  </fieldset>

                  <fieldset className={styles.group}>
                    <legend className={styles.groupTitle}>Votre demande</legend>
                    <div
                      role="radiogroup"
                      aria-labelledby="contact-type-label"
                      className={styles.typeBlock}
                    >
                      <p id="contact-type-label" className={styles.label}>
                        Type de demande *
                      </p>
                      <div className={styles.types}>
                        {TYPES.map((t, i) => (
                          <button
                            key={t.api}
                            type="button"
                            role="radio"
                            aria-checked={values.type === i}
                            aria-invalid={Boolean(errors.request) && values.type === null}
                            className={`${styles.type} ${values.type === i ? styles.typeActive : ''}`}
                            onClick={() => update('type', i)}
                          >
                            {t.label}
                          </button>
                        ))}
                      </div>
                    </div>
                    <label className={styles.label} htmlFor="contact-message">
                      Message *
                    </label>
                    <textarea
                      id="contact-message"
                      className={styles.textarea}
                      placeholder="Décrivez votre besoin ou posez-nous votre question…"
                      maxLength={5000}
                      value={values.message}
                      aria-invalid={Boolean(errors.request) && !values.message.trim()}
                      aria-describedby={errors.request ? 'contact-message-erreur' : undefined}
                      onChange={(e) => update('message', e.target.value)}
                    />
                    {errors.request && (
                      <p id="contact-message-erreur" className={styles.error}>
                        {errors.request}
                      </p>
                    )}
                    <p className={styles.privacy}>
                      Vos informations servent uniquement à traiter votre demande. N’envoyez aucune
                      donnée scolaire ou document personnel.
                    </p>
                    <Link to={publicRoutes.privacy} className={styles.privacyLink}>
                      Consulter la politique de confidentialité →
                    </Link>
                  </fieldset>
                </div>

                {alert && (
                  <p className={styles.alert} role="alert">
                    {alert === 'network'
                      ? 'La connexion a été interrompue. Votre message est conservé.'
                      : 'Trop de tentatives. Veuillez réessayer plus tard.'}
                  </p>
                )}

                <div className={styles.footer}>
                  <p className={styles.required}>* Champs obligatoires</p>
                  {alert === 'network' ? (
                    <Button
                      variant="primary"
                      className={styles.primary}
                      onClick={() => void send()}
                    >
                      Réessayer
                    </Button>
                  ) : alert === 'rate-limited' ? (
                    <Button
                      variant="primary"
                      className={styles.primary}
                      onClick={() => setAlert(null)}
                    >
                      Réessayer plus tard
                    </Button>
                  ) : (
                    <Button type="submit" variant="primary" className={styles.primary}>
                      Vérifier ma demande
                    </Button>
                  )}
                </div>
              </form>
            )}

            {step === 'review' && values.type !== null && (
              <div className={styles.form}>
                <h2 id="formulaire-titre" className={styles.formTitle}>
                  Vérifiez votre demande.
                </h2>
                <p className={styles.reviewIntro}>
                  Relisez vos informations avant de les transmettre à notre équipe.
                </p>
                <div className={styles.columns}>
                  <div>
                    <h3 className={styles.groupTitle}>Vos coordonnées</h3>
                    <dl className={styles.summary}>
                      <SummaryRow label="Nom complet" value={values.name.trim()} />
                      <SummaryRow label="Adresse e-mail" value={values.email.trim()} />
                      <SummaryRow label="Organisation" value={values.organisation.trim()} />
                      <SummaryRow label="Fonction" value={values.function.trim()} />
                    </dl>
                  </div>
                  <div>
                    <h3 className={styles.groupTitle}>Votre demande</h3>
                    <p className={styles.summaryType}>{TYPES[values.type].label}</p>
                    <p className={styles.summaryMessage}>{values.message.trim()}</p>
                    <p className={styles.summaryPrivacy}>
                      Votre demande sera utilisée pour vous répondre. Aucun compte n’est créé
                      automatiquement.
                    </p>
                  </div>
                </div>
                <div className={`${styles.footer} ${styles.reviewFooter}`}>
                  <Button variant="secondary" className={styles.back} onClick={() => show('form')}>
                    Modifier
                  </Button>
                  <Button variant="primary" className={styles.primary} onClick={() => void send()}>
                    Envoyer ma demande
                  </Button>
                </div>
              </div>
            )}

            {step === 'sending' && (
              <div className={styles.center} role="status">
                <h2 id="formulaire-titre" className={styles.sendingTitle}>
                  Envoi de votre demande…
                </h2>
                <p className={styles.sendingText}>Veuillez ne pas fermer cette page.</p>
                <div className={styles.progress} aria-hidden="true">
                  <span className={styles.progressBar} />
                </div>
              </div>
            )}

            {step === 'sent' && (
              <div className={styles.center}>
                <h2 id="formulaire-titre" className={styles.sentTitle}>
                  Demande envoyée
                </h2>
                <p className={styles.sentText}>
                  Merci pour votre intérêt. Notre équipe prendra connaissance de votre message.
                </p>
                <div className={styles.reference}>
                  <p className={styles.referenceLabel}>Référence de votre demande</p>
                  <p className={styles.referenceValue}>{reference}</p>
                </div>
                <p className={styles.sentInfo}>
                  Conservez cette référence pour vos prochains échanges.
                </p>
                <ButtonLink variant="primary" to={publicRoutes.home} className={styles.primary}>
                  Retour à l’accueil
                </ButtonLink>
              </div>
            )}
          </div>
        </Container>
      </section>
    </>
  )
}

type FieldProps = {
  id: string
  label: string
  placeholder: string
  value: string
  error?: string
  type?: string
  autoComplete?: string
  onChange: (value: string) => void
}

/** « PUB-04 / Champ / … » : libellé, saisie 49 px, message d'erreur. */
function Field({
  id,
  label,
  placeholder,
  value,
  error,
  type = 'text',
  autoComplete,
  onChange,
}: FieldProps) {
  return (
    <div className={styles.field}>
      <label className={styles.label} htmlFor={id}>
        {label}
      </label>
      <input
        id={id}
        className={styles.input}
        type={type}
        placeholder={placeholder}
        autoComplete={autoComplete}
        maxLength={191}
        value={value}
        aria-invalid={Boolean(error)}
        aria-describedby={error ? `${id}-erreur` : undefined}
        onChange={(e) => onChange(e.target.value)}
      />
      <p id={`${id}-erreur`} className={styles.error}>
        {error}
      </p>
    </div>
  )
}

function SummaryRow({ label, value }: { label: string; value: string }) {
  if (!value) return null
  return (
    <div className={styles.summaryRow}>
      <dt>{label}</dt>
      <dd>{value}</dd>
    </div>
  )
}
