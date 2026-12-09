import { useEffect, useRef, useState, type CSSProperties } from 'react'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { ButtonLink } from '@/components/ui/Button'
import { Container } from '@/components/ui/Container'
import apprendre from '@/assets/public/photos/living-campus-apprendre.jpg'
import construire from '@/assets/public/photos/living-campus-construire.jpg'
import decouvrir from '@/assets/public/photos/living-campus-decouvrir.jpg'
import partager from '@/assets/public/photos/living-campus-partager.jpg'
import styles from './HeroScenes.module.css'

/**
 * PUB-01 « Living Campus V5 · Cinematic Scroll » — défilement immersif.
 * Les 4 scènes des maquettes (SECTION|hero, hero-scene-1 à 3) partagent une même scène fixée à l'écran
 * (position: sticky) : chaque hauteur d'écran défilée fait passer à la scène suivante. Les photographies
 * gardent le même ordre ; l'active s'agrandit et les autres se rétractent (SMART_ANIMATE 450 ms
 * EASE_IN_AND_OUT), titre et texte apparaissent en fondu. Les photographies défilent vers la scène visée
 * (SCROLL_TO, ancres #accueil, #scene-2…4).
 */
type Scene = { key: string; label: string; line1: string; line2: string; text: string }

const SCENES: Scene[] = [
  {
    key: 'decouvrir',
    label: 'Découvrir',
    line1: 'Une génération.',
    line2: 'Un avenir connecté.',
    text: 'Découvrez la vie universitaire sous un nouveau regard.',
  },
  {
    key: 'apprendre',
    label: 'Apprendre',
    line1: 'Apprendre.',
    line2: 'Sans frontières.',
    text: 'Retrouvez vos cours, ressources et informations académiques selon vos droits.',
  },
  {
    key: 'partager',
    label: 'Partager',
    line1: 'Partager.',
    line2: 'Grandir ensemble.',
    text: 'Des espaces d’échange et de collaboration, selon les fonctionnalités activées.',
  },
  {
    key: 'construire',
    label: 'Construire',
    line1: 'Construire.',
    line2: 'Son avenir.',
    text: 'Découvrez les futurs services d’insertion et les opportunités professionnelles.',
  },
]

/** Ordre fixe des photographies dans la rangée (index de scène). */
const PHOTO_ORDER = [1, 0, 2, 3]
const PHOTOS: Record<string, string> = { decouvrir, apprendre, partager, construire }

const sceneId = (index: number) => (index === 0 ? 'accueil' : `scene-${index + 1}`)

function scrollToId(id: string) {
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

const LAST = SCENES.length - 1

export function HeroScenes() {
  const trackRef = useRef<HTMLDivElement>(null)
  const stageRef = useRef<HTMLElement>(null)
  const [index, setIndex] = useState(0)

  useEffect(() => {
    const track = trackRef.current
    const stage = stageRef.current
    if (!track || !stage) return
    let frame = 0

    const headerHeight = () => document.querySelector('header')?.getBoundingClientRect().height ?? 0

    // Une scène par hauteur d'écran visible sous l'en-tête.
    const measure = () => {
      const header = headerHeight()
      const step = Math.max(window.innerHeight - header, 1)
      const stageHeight = stage.offsetHeight
      track.style.setProperty('--hero-step', `${step}px`)
      track.style.setProperty('--hero-stage', `${stageHeight}px`)
      // Si la scène dépasse l'écran, elle se fixe par le bas pour rester lisible jusqu'aux commandes.
      track.style.setProperty(
        '--hero-top',
        `${Math.min(header, window.innerHeight - stageHeight)}px`,
      )
      return { header, step }
    }

    const update = () => {
      frame = 0
      const { header, step } = measure()
      const progress = (header - track.getBoundingClientRect().top) / step
      setIndex(Math.min(LAST, Math.max(0, Math.round(progress))))
    }
    const schedule = () => {
      if (!frame) frame = requestAnimationFrame(update)
    }

    update()
    const observer = new ResizeObserver(schedule)
    observer.observe(stage)
    window.addEventListener('scroll', schedule, { passive: true })
    window.addEventListener('resize', schedule)
    return () => {
      cancelAnimationFrame(frame)
      observer.disconnect()
      window.removeEventListener('scroll', schedule)
      window.removeEventListener('resize', schedule)
    }
  }, [])

  const scene = SCENES[index]

  return (
    <div ref={trackRef} className={styles.track}>
      {SCENES.map((s, i) => (
        <span
          key={s.key}
          id={sceneId(i)}
          className={styles.anchor}
          style={{ '--i': i } as CSSProperties}
        />
      ))}

      <section
        ref={stageRef}
        className={styles.stage}
        aria-roledescription="carrousel"
        aria-label="Living Campus"
      >
        <Container className={styles.inner}>
          <p className={styles.eyebrow}>CONNECTER. APPRENDRE. RÉUSSIR.</p>
          <h1 key={`t-${scene.key}`} className={`${styles.title} ${styles.fade}`}>
            <span className={styles.line1}>{scene.line1}</span>
            <span className={styles.line2}>{scene.line2}</span>
          </h1>
          <span className={styles.accent} aria-hidden="true" />

          <div className={styles.photos}>
            {PHOTO_ORDER.map((photoIndex) => {
              const photo = SCENES[photoIndex]
              const active = photoIndex === index
              return (
                <button
                  key={photo.key}
                  type="button"
                  className={`${styles.photo} ${active ? styles.active : ''}`}
                  aria-label={`Scène ${photoIndex + 1} — ${photo.label}`}
                  aria-current={active ? 'step' : undefined}
                  onClick={() => !active && scrollToId(sceneId(photoIndex))}
                >
                  <img src={PHOTOS[photo.key]} alt="" />
                  <span className={styles.caption} aria-hidden={!active}>
                    {String(photoIndex + 1).padStart(2, '0')} — {photo.label}
                  </span>
                </button>
              )
            })}
          </div>

          <p key={`p-${scene.key}`} className={`${styles.text} ${styles.fade}`} aria-live="polite">
            {scene.text}
          </p>

          <div className={styles.ctas}>
            <ButtonLink variant="primary" to={publicRoutes.join} className={styles.join}>
              Rejoindre mon établissement
            </ButtonLink>
            <ButtonLink variant="secondary" to={publicRoutes.features} className={styles.discover}>
              Découvrir la plateforme
            </ButtonLink>
          </div>

          {/* Compteur, flèche ←, étapes et bouton « Suivant / Explorer » retirés à la demande du porteur (2026-12-08) :
              le défilement seul fait avancer les scènes ; les photographies restent cliquables. */}
        </Container>
      </section>
    </div>
  )
}
