import { useState, type MouseEvent } from 'react'
import { Link } from 'react-router'
import decouvrir from '@/assets/public/photos/living-campus-decouvrir.jpg'
import { scrollToSection } from '@/components/navigation/inPageSections'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { ButtonLink } from '@/components/ui/Button'
import { Container } from '@/components/ui/Container'
import { Icon, type IconName } from '@/components/ui/Icon'
import { ProfileExplorer } from './features/ProfileExplorer'
import styles from './FeaturesPage.module.css'

/** Canaux (« Application mobile » / « Plateforme Web »). */
const CHANNELS: { icon: IconName; name: string; use: string }[] = [
  { icon: 'phone', name: 'Application mobile', use: 'Suivre son quotidien universitaire.' },
  { icon: 'grid', name: 'Plateforme Web', use: 'Gérer et approfondir ses activités.' },
]

/** Conditions d'accès et orientation. */
const ACCESS = [
  {
    profile: 'Vous êtes étudiant',
    text: 'Demandez votre rattachement à votre établissement.',
    label: 'Rejoindre',
    to: publicRoutes.join,
  },
  {
    profile: 'Vous faites partie d’une équipe',
    text: 'Connectez-vous avec votre accès universitaire habilité.',
    label: 'Se connecter',
    to: publicRoutes.login,
  },
  {
    profile: 'Vous représentez une structure',
    text: 'Établissement ou entreprise : contactez l’équipe du projet.',
    label: 'Contacter le projet',
    to: publicRoutes.contact,
  },
]

function toSection(id: string) {
  return (event: MouseEvent<HTMLAnchorElement>) => {
    event.preventDefault()
    scrollToSection(id)
  }
}

/**
 * PUB-02 — Fonctionnalités, d'après la maquette fournie par le porteur le 2026-12-08 (KNOWN_ISSUES E14) :
 * héros à photographie, explorateur par profil, mobile et Web, accès, à propos.
 * Couleurs CAMPUS CONNECT (variables --cc-*). Ancres : `profils` (en-tête, pied de page), `acces`.
 */
export function FeaturesPage() {
  const [profile, setProfile] = useState(0)

  return (
    <>
      {/* Présentation */}
      <section className={styles.hero} aria-labelledby="pub02-titre">
        <img className={styles.heroPhoto} src={decouvrir} alt="" />
        <Container className={styles.heroInner}>
          <div className={styles.heroContent}>
            <p className={styles.eyebrow}>CAMPUS CONNECT</p>
            <h1 id="pub02-titre" className={styles.heroTitle}>
              La vie universitaire,{' '}
              <span className={styles.heroAccent}>plus simple et connectée.</span>
            </h1>
            <p className={styles.heroLead}>
              Des cours aux démarches administratives, retrouvez les services numériques de votre
              établissement, adaptés à votre rôle.
            </p>
            <div className={styles.heroActions}>
              <a href="#profils" className={styles.primaryLink} onClick={toSection('profils')}>
                Explorer les fonctionnalités <span aria-hidden="true">→</span>
              </a>
              <a href="#acces" className={styles.secondaryLink} onClick={toSection('acces')}>
                Comment accéder ?
              </a>
            </div>
          </div>
        </Container>
      </section>

      {/* Explorer par profil */}
      <section id="profils" className={styles.profiles} aria-labelledby="profils-titre">
        <Container>
          <div className={styles.splitHead}>
            <div>
              <p className={styles.eyebrow}>EXPLORER PAR PROFIL</p>
              <h2 id="profils-titre" className={styles.sectionTitle}>
                À chacun son espace.
              </h2>
            </div>
            <p className={styles.sectionText}>
              Choisissez votre profil pour découvrir les fonctionnalités qui correspondent à votre
              quotidien universitaire.
            </p>
          </div>
          <ProfileExplorer active={profile} onChange={setProfile} />
        </Container>
      </section>

      {/* Mobile et Web */}
      <section className={styles.channels} aria-labelledby="canaux-titre">
        <Container className={styles.channelsInner}>
          <div>
            <p className={styles.eyebrow}>MOBILE ET WEB</p>
            <h2 id="canaux-titre" className={styles.sectionTitle}>
              Votre campus, <span className={styles.titleBreak}>où que vous soyez.</span>
            </h2>
            <p className={`${styles.sectionText} ${styles.channelsText}`}>
              Retrouvez vos cours, vos informations et vos démarches sur votre téléphone ou votre
              ordinateur, selon les services ouverts par votre établissement.
            </p>
          </div>
          <ul className={styles.channelList}>
            {CHANNELS.map((channel) => (
              <li key={channel.name} className={styles.channel}>
                <span className={styles.channelIcon} aria-hidden="true">
                  <Icon name={channel.icon} size={24} />
                </span>
                <span>
                  <span className={styles.channelName}>{channel.name}</span>
                  <span className={styles.channelUse}>{channel.use}</span>
                </span>
              </li>
            ))}
          </ul>
        </Container>
      </section>

      {/* Accès */}
      <section id="acces" className={styles.access} aria-labelledby="acces-titre">
        <Container>
          <div className={styles.splitHead}>
            <div>
              <p className={styles.eyebrow}>COMMENCER</p>
              <h2 id="acces-titre" className={styles.sectionTitle}>
                Comment accéder aux services ?
              </h2>
            </div>
            <p className={styles.sectionText}>
              Les données privées nécessitent une identité vérifiée et des habilitations actives.
            </p>
          </div>
          <ul className={styles.accessList}>
            {ACCESS.map((item) => (
              <li key={item.profile} className={styles.accessItem}>
                <h3 className={styles.accessProfile}>{item.profile}</h3>
                <p className={styles.accessText}>{item.text}</p>
                <Link to={item.to} className={styles.accessLink}>
                  {item.label} <span aria-hidden="true">→</span>
                </Link>
              </li>
            ))}
          </ul>
        </Container>
      </section>

      {/* À propos */}
      <section className={styles.about} aria-labelledby="a-propos-titre">
        <Container className={styles.aboutInner}>
          <div>
            <p className={styles.eyebrow}>À PROPOS DE CAMPUS CONNECT</p>
            <h2 id="a-propos-titre" className={styles.sectionTitle}>
              Connecter. Apprendre. Réussir.
            </h2>
            <p className={styles.sectionText}>
              Une plateforme commune pour l’enseignement supérieur en Côte d’Ivoire, avec des
              données privées séparées par établissement.
            </p>
          </div>
          <ButtonLink variant="secondary" to={publicRoutes.help} className={styles.aboutButton}>
            Consulter l’aide <span aria-hidden="true">→</span>
          </ButtonLink>
        </Container>
      </section>
    </>
  )
}
