import decouvrir from '@/assets/public/photos/living-campus-decouvrir.jpg'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { ButtonLink } from '@/components/ui/Button'
import { Container } from '@/components/ui/Container'
import { Illustration } from './Illustration'
import { STEP_PREVIEWS } from './illustrations'
import { Eyebrow } from './SectionHeading'
import styles from './HowItWorks.module.css'

const STEPS = [
  {
    title: 'Créer ou réutiliser votre compte',
    text: 'Identifiez-vous avec votre compte CAMPUS CONNECT. Si vous n’en avez pas, suivez le parcours de rattachement prévu.',
    action: {
      label: 'Accéder à la connexion',
      to: publicRoutes.login,
      variant: 'secondary' as const,
    },
  },
  {
    title: 'Choisir votre établissement',
    text: 'Sélectionnez votre établissement et, si nécessaire, transmettez votre demande de rattachement. Sa validation conditionne l’accès.',
    action: {
      label: 'Demander un rattachement',
      to: publicRoutes.join,
      variant: 'primary' as const,
    },
  },
  {
    title: 'Accéder à votre espace',
    text: 'Après authentification et vérification des droits, retrouvez les services disponibles pour votre rôle et votre établissement.',
    action: { label: 'Se connecter', to: publicRoutes.login, variant: 'secondary' as const },
  },
]

/**
 * PUB-01 SECTION|about — « Comment ça marche ? » : trois étapes pour rejoindre CAMPUS CONNECT.
 * Utilisée sur l'accueil (ancre « À propos » de la maquette) et sur la page « À propos ».
 */
export function HowItWorks({ id }: { id: string }) {
  const titleId = `${id}-titre`
  return (
    <section id={id} className={styles.about} aria-labelledby={titleId}>
      <Container className={styles.aboutGrid}>
        <div className={styles.aboutIntro}>
          <Eyebrow className={styles.eyebrowSmall}>COMMENT ÇA MARCHE ?</Eyebrow>
          <h2 id={titleId} className={styles.aboutTitle}>
            Votre parcours commence ici.
          </h2>
          <p className={styles.aboutSubtitle}>Trois étapes pour rejoindre CAMPUS CONNECT.</p>
          <p className={styles.aboutText}>
            Un accès guidé, selon votre établissement et les droits qui vous sont attribués.
          </p>
          <img className={styles.aboutPhoto} src={decouvrir} alt="" />
          <p className={styles.aboutCaption}>UNE EXPÉRIENCE QUI VOUS ACCOMPAGNE</p>
        </div>

        <div className={styles.stepsColumn}>
          <ol className={styles.steps}>
            {STEPS.map((step, i) => (
              <li key={step.title} className={styles.step}>
                <span
                  className={`${styles.stepNum} ${i === 1 ? styles.stepNumSolar : ''}`}
                  aria-hidden="true"
                >
                  {String(i + 1).padStart(2, '0')}
                </span>
                <h3 className={styles.stepTitle}>{step.title}</h3>
                <p className={styles.stepText}>{step.text}</p>
                <Illustration set={STEP_PREVIEWS[i]} className={styles.stepPreview} />
                <ButtonLink
                  variant={step.action.variant}
                  to={step.action.to}
                  className={styles.stepAction}
                >
                  {step.action.label}
                </ButtonLink>
              </li>
            ))}
          </ol>
          <p className={styles.stepsNote}>
            L’accès aux fonctionnalités dépend des droits, du rôle et des modules activés.
          </p>
        </div>
      </Container>
    </section>
  )
}
