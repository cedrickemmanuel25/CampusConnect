import type { MouseEvent } from 'react'
import { Link } from 'react-router'
import apprendre from '@/assets/public/photos/living-campus-apprendre.jpg'
import partager from '@/assets/public/photos/living-campus-partager.jpg'
import { scrollToSection } from '@/components/navigation/inPageSections'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { ButtonLink } from '@/components/ui/Button'
import { Container } from '@/components/ui/Container'
import { COMMUNITY, IN_PAGE, PRINCIPLES } from './about/content'
import { Eyebrow } from './home/SectionHeading'
import styles from './AboutPage.module.css'

function toSection(id: string) {
  return (event: MouseEvent<HTMLAnchorElement>) => {
    event.preventDefault()
    scrollToSection(id)
  }
}

/**
 * Page « À propos » (`/a-propos`) — écran hors maquette Figma, d'après la maquette image fournie par le
 * porteur le 2026-12-08 (KNOWN_ISSUES E13) : présentation, ambition, « Dans cette page », projet, vision,
 * principes, communauté, appel à l'action. Couleurs CAMPUS CONNECT (variables --cc-*).
 */
export function AboutPage() {
  return (
    <>
      {/* Présentation */}
      <section className={styles.hero} aria-labelledby="about-title">
        <Container>
          <nav aria-label="Fil d’Ariane" className={styles.breadcrumb}>
            <Link to={publicRoutes.home}>Accueil</Link>
            <span aria-hidden="true">/</span>
            <span aria-current="page">À propos</span>
          </nav>

          <div className={styles.heroHead}>
            <div>
              <Eyebrow>À PROPOS DE CAMPUS CONNECT</Eyebrow>
              <h1 id="about-title" className={styles.heroTitle}>
                Relier les campus. <span className={styles.accent}>Ouvrir les possibles.</span>
              </h1>
            </div>
            <p className={styles.heroLead}>
              Un projet numérique pensé pour rapprocher les étudiants, les enseignants et les
              établissements d’enseignement supérieur en Côte d’Ivoire.
            </p>
          </div>

          <div className={styles.feature}>
            <img className={styles.featurePhoto} src={partager} alt="" />
            <div className={styles.ambition}>
              <p className={styles.label}>NOTRE AMBITION</p>
              <p className={styles.ambitionTitle}>
                Connecter.
                <br />
                Apprendre.
                <br />
                Réussir.
              </p>
              <p className={styles.ambitionText}>
                Un environnement commun, au service de chaque parcours universitaire.
              </p>
              <a href="#vision" className={styles.textLink} onClick={toSection('vision')}>
                Découvrir notre vision <span aria-hidden="true">→</span>
              </a>
            </div>
          </div>
        </Container>
      </section>

      {/* Dans cette page */}
      <nav className={styles.inPage} aria-label="Dans cette page">
        <Container className={styles.inPageInner}>
          <p className={styles.inPageLabel}>Dans cette page</p>
          <ul className={styles.inPageList}>
            {IN_PAGE.map((item) => (
              <li key={item.id}>
                <a href={`#${item.id}`} onClick={toSection(item.id)}>
                  {item.label}
                </a>
              </li>
            ))}
          </ul>
        </Container>
      </nav>

      {/* Le projet */}
      <section id="origine" className={styles.section} aria-labelledby="origine-titre">
        <Container className={styles.split}>
          <div>
            <Eyebrow>LE PROJET</Eyebrow>
            <h2 id="origine-titre" className={styles.sectionTitle}>
              Un point de départ&nbsp;: simplifier la vie universitaire.
            </h2>
          </div>
          <div className={styles.prose}>
            <p>
              Les informations académiques, les ressources pédagogiques et les démarches
              administratives sont parfois réparties entre plusieurs outils. Cette dispersion peut
              compliquer le quotidien des étudiants et des équipes universitaires.
            </p>
            <p>
              Campus Connect est né de la volonté de réunir ces services dans un environnement
              numérique cohérent, accessible et adapté aux besoins de l’enseignement supérieur
              ivoirien.
            </p>
          </div>
        </Container>
      </section>

      {/* Notre vision */}
      <section
        id="vision"
        className={`${styles.section} ${styles.tinted}`}
        aria-labelledby="vision-titre"
      >
        <Container className={styles.vision}>
          <img className={styles.visionPhoto} src={apprendre} alt="" loading="lazy" />
          <div>
            <Eyebrow>NOTRE VISION</Eyebrow>
            <h2 id="vision-titre" className={styles.sectionTitle}>
              Construire un écosystème universitaire connecté.
            </h2>
            <p className={styles.body}>
              Notre ambition est d’accompagner la transformation numérique des établissements, de
              faciliter l’accès à l’information et de favoriser la réussite académique. La
              plateforme a vocation à évoluer progressivement, selon les besoins et les services
              ouverts par chaque établissement.
            </p>
            <Link to={publicRoutes.features} className={styles.textLink}>
              Découvrir les fonctionnalités <span aria-hidden="true">↗</span>
            </Link>
          </div>
        </Container>
      </section>

      {/* Nos principes */}
      <section id="principes" className={styles.section} aria-labelledby="principes-titre">
        <Container>
          <div className={styles.splitHead}>
            <div>
              <Eyebrow>NOTRE APPROCHE</Eyebrow>
              <h2 id="principes-titre" className={styles.sectionTitle}>
                Trois principes fondateurs.
              </h2>
            </div>
            <p className={styles.headText}>
              Un environnement numérique partagé, qui respecte l’organisation et les responsabilités
              propres à chaque établissement.
            </p>
          </div>
          <ul className={styles.principles}>
            {PRINCIPLES.map((item) => (
              <li key={item.title} className={styles.principle}>
                <span className={styles.principleBar} aria-hidden="true" />
                <h3 className={styles.principleTitle}>{item.title}</h3>
                <p className={styles.principleText}>{item.text}</p>
              </li>
            ))}
          </ul>
        </Container>
      </section>

      {/* Notre communauté */}
      <section
        id="communaute"
        className={`${styles.section} ${styles.tinted}`}
        aria-labelledby="communaute-titre"
      >
        <Container className={styles.split}>
          <div>
            <Eyebrow>NOTRE COMMUNAUTÉ</Eyebrow>
            <h2 id="communaute-titre" className={styles.sectionTitle}>
              Pour celles et ceux qui font vivre l’université.
            </h2>
            <p className={styles.body}>
              Campus Connect est conçu autour des différents acteurs de l’enseignement supérieur,
              avec des services adaptés à leurs responsabilités et à leurs droits d’accès.
            </p>
          </div>
          <dl className={styles.community}>
            {COMMUNITY.map((item) => (
              <div key={item.name} className={styles.communityRow}>
                <dt>{item.name}</dt>
                <dd>{item.text}</dd>
              </div>
            ))}
          </dl>
        </Container>
      </section>

      {/* Construisons la suite */}
      <section className={styles.section} aria-labelledby="suite-titre">
        <Container className={styles.cta}>
          <div>
            <Eyebrow>CONSTRUISONS LA SUITE</Eyebrow>
            <h2 id="suite-titre" className={styles.sectionTitle}>
              Faisons avancer l’université ensemble.
            </h2>
            <p className={styles.body}>
              Vous représentez un établissement ou souhaitez en savoir plus sur Campus Connect ?
              Échangeons autour du projet.
            </p>
          </div>
          <div className={styles.ctaActions}>
            <ButtonLink
              variant="primary"
              size={48}
              to={publicRoutes.contact}
              className={styles.ctaButton}
            >
              Contacter le projet <span aria-hidden="true">↗</span>
            </ButtonLink>
            <ButtonLink
              variant="secondary"
              size={48}
              to={publicRoutes.institutions}
              className={`${styles.ctaButton} ${styles.ctaSecondary}`}
            >
              Voir les établissements
            </ButtonLink>
          </div>
        </Container>
      </section>
    </>
  )
}
