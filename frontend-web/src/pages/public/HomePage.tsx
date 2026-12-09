import { publicRoutes } from '@/components/navigation/publicRoutes'
import { Accordion, type AccordionItem } from '@/components/ui/Accordion'
import { ButtonLink } from '@/components/ui/Button'
import { Container } from '@/components/ui/Container'
import portrait from '@/assets/public/photos/portrait-experience-mobile.jpg'
import { CampusChapters } from './home/CampusChapters'
import { HeroScenes } from './home/HeroScenes'
import { Illustration } from './home/Illustration'
import { HowItWorks } from './home/HowItWorks'
import { APP_PRESENTATION } from './home/illustrations'
import { Eyebrow } from './home/SectionHeading'
import styles from './HomePage.module.css'

/**
 * PUB-01 — Accueil « Living Campus V5 · Cinematic Scroll » (Desktop 1440, Tablette 768, Mobile Web 390).
 * Ordre des sections : hero (4 scènes), espaces, comment ça marche, application mobile, FAQ, appel à l'action.
 * Section « Human Stories » (SECTION|profiles) masquée sur décision du porteur (2026-12-07) :
 * pas de témoignages autorisés à ce jour.
 */
const FAQ: AccordionItem[] = [
  {
    question: 'Qui peut utiliser CAMPUS CONNECT ?',
    answer:
      'Les étudiants, enseignants et équipes des établissements selon leurs habilitations, ainsi que les entreprises vérifiées pour les services professionnels prévus.',
  },
  {
    question: 'Comment rejoindre mon établissement ?',
    answer:
      'Connectez-vous, choisissez votre établissement et suivez, si nécessaire, la demande de rattachement. L’accès dépend de sa validation.',
  },
  {
    question: 'L’application mobile est-elle disponible ?',
    answer:
      'Sa publication n’est pas encore confirmée. Les liens officiels seront proposés après publication. Les usages dépendent de votre profil.',
  },
  {
    question: 'Mes informations sont-elles publiques ?',
    answer:
      'Non. Les informations universitaires personnelles sont réservées aux utilisateurs habilités. Le site vitrine ne publie aucune donnée scolaire privée.',
  },
]

export function HomePage() {
  return (
    <>
      <HeroScenes />

      {/* SECTION|features — « Nos espaces » */}
      <section id="espaces" className={styles.features} aria-labelledby="espaces-titre">
        <Container>
          <div className={styles.featuresHead}>
            <div>
              <Eyebrow>NOS ESPACES</Eyebrow>
              <h2 id="espaces-titre" className={styles.featuresTitle}>
                <span className={styles.featuresLine1}>Quatre espaces.</span>
                <span className={styles.featuresLine2}>Un seul écosystème.</span>
              </h2>
            </div>
            <p className={styles.featuresText}>
              Des services complémentaires pour accompagner la vie universitaire, selon votre profil
              et votre établissement.
            </p>
          </div>
          <CampusChapters />
        </Container>
      </section>

      {/* SECTION|about — « Comment ça marche ? » (cible de l'ancre « À propos » sur l'accueil) */}
      <HowItWorks id="a-propos" />

      {/* SECTION|app — application mobile (badges des magasins masqués : application non publiée) */}
      <section className={styles.app} aria-labelledby="application-titre">
        <Container className={styles.appGrid}>
          <div className={styles.appIntro}>
            <Eyebrow className={styles.eyebrowWide}>APPLICATION MOBILE</Eyebrow>
            <h2 id="application-titre" className={styles.appTitle}>
              <span className={styles.appLine1}>CAMPUS CONNECT</span>
              <span className={styles.appLine2}>sur mobile</span>
            </h2>
            <p className={styles.appSubtitle}>Toute votre vie universitaire dans votre poche.</p>
            <p className={styles.appText}>
              Une application unique pour les usages autorisés des étudiants, enseignants et équipes
              d’établissement.
            </p>
            <ButtonLink
              variant="primary"
              soft
              to={publicRoutes.features}
              className={styles.appAction}
            >
              Découvrir l’application
            </ButtonLink>
            <p className={styles.appNote}>
              Publication non confirmée · liens officiels après publication.
            </p>
          </div>
          <Illustration set={APP_PRESENTATION} className={styles.appPresentation} />
        </Container>
      </section>

      {/* SECTION|faq */}
      <section className={styles.faq} aria-labelledby="faq-titre">
        <Container className={styles.faqGrid}>
          <img className={styles.faqPhoto} src={portrait} alt="" />
          <div className={styles.faqIntro}>
            <p className={styles.faqEyebrow}>BESOIN D’AIDE ?</p>
            <h2 id="faq-titre" className={styles.faqTitle}>
              Questions fréquentes
            </h2>
            <p className={styles.faqText}>Les premières réponses pour comprendre la plateforme.</p>
          </div>
          <div className={styles.faqList}>
            <Accordion items={FAQ} className={styles.faqAccordion} />
            <ButtonLink
              variant="secondary"
              soft
              to={publicRoutes.help}
              className={styles.faqAction}
            >
              Consulter l’aide publique
            </ButtonLink>
          </div>
        </Container>
      </section>

      {/* SECTION|cta */}
      <section className={styles.cta} aria-labelledby="cta-titre">
        <Container>
          <span className={styles.ctaAccent} aria-hidden="true" />
          <div className={styles.ctaRow}>
            <div>
              <h2 id="cta-titre" className={styles.ctaTitle}>
                Votre établissement, connecté.
              </h2>
              <p className={styles.ctaText}>
                Vous représentez un établissement ? Découvrez le projet et demandez une
                démonstration.
              </p>
            </div>
            <ButtonLink
              variant="secondary"
              soft
              to={publicRoutes.contact}
              className={styles.ctaAction}
            >
              Demander une démonstration
            </ButtonLink>
          </div>
        </Container>
      </section>
    </>
  )
}
