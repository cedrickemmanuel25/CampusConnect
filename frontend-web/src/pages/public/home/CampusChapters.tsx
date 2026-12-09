import { useEffect, useRef, useState, type CSSProperties } from 'react'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { ButtonLink } from '@/components/ui/Button'
import administratif from '@/assets/public/photos/campus-chapters-administration.jpg'
import academique from '@/assets/public/photos/living-campus-apprendre.jpg'
import professionnel from '@/assets/public/photos/living-campus-construire.jpg'
import communautaire from '@/assets/public/photos/living-campus-partager.jpg'
import styles from './CampusChapters.module.css'

/**
 * « Nos espaces » — contenus de « Campus Chapters · Galerie interactive » (Académique, Administratif,
 * Communautaire, Professionnel), mise en forme choisie par le porteur (2026-12-08) : 4 cartes complètes
 * sur une même ligne (photographie 4:3 entière, nom, accroche, texte, 3 points, note, lien).
 * Desktop : grille de 4 colonnes. Tablette / Mobile Web : même ligne, défilement horizontal au doigt.
 * Immersion : à l'arrivée de la section, les cartes montent l'une après l'autre ; au survol, la carte se
 * soulève et sa photographie se resserre.
 */
type Space = {
  key: string
  name: string
  photo: string
  tagline: string
  text: string
  items: string[]
  note: string
}

const SPACES: Space[] = [
  {
    key: 'academique',
    name: 'Académique',
    photo: academique,
    tagline: 'Apprendre. Progresser.',
    text: 'Retrouvez les services qui accompagnent votre parcours d’apprentissage.',
    items: [
      'Cours et ressources',
      'Emplois du temps et évaluations',
      'Résultats publiés et parcours',
    ],
    note: 'Services selon votre profil',
  },
  {
    key: 'administratif',
    name: 'Administratif',
    photo: administratif,
    tagline: 'Simplifier. Avancer.',
    text: 'Suivez les démarches universitaires et votre parcours institutionnel.',
    items: [
      'Rattachement et inscriptions',
      'Parcours et documents universitaires',
      'Démarches et demandes universitaires',
    ],
    note: 'Services selon votre établissement',
  },
  {
    key: 'communautaire',
    name: 'Communautaire',
    photo: communautaire,
    tagline: 'Partager. Collaborer.',
    text: 'Créez des liens autour de la vie universitaire.',
    items: ['Échanges et groupes', 'Annonces et événements', 'Collaboration entre étudiants'],
    note: 'Selon les services proposés',
  },
  {
    key: 'professionnel',
    name: 'Professionnel',
    photo: professionnel,
    tagline: 'Préparer. Construire.',
    text: 'Découvrez les services d’insertion et les opportunités professionnelles.',
    items: ['Stages et offres d’emploi', 'Profil et candidatures', 'Accompagnement à l’insertion'],
    note: 'Selon les services proposés',
  },
]

const num = (i: number) => String(i + 1).padStart(2, '0')

export function CampusChapters() {
  const [visible, setVisible] = useState(false)
  const rowRef = useRef<HTMLUListElement>(null)

  // Entrée des cartes quand la rangée arrive à l'écran (une seule fois).
  useEffect(() => {
    const row = rowRef.current
    if (!row) return
    const observer = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          setVisible(true)
          observer.disconnect()
        }
      },
      { threshold: 0.2 },
    )
    observer.observe(row)
    return () => observer.disconnect()
  }, [])

  return (
    <ul ref={rowRef} className={`${styles.row} ${visible ? styles.rowVisible : ''}`}>
      {SPACES.map((space, i) => (
        <li key={space.key} className={styles.card} style={{ '--i': i } as CSSProperties}>
          <div className={styles.photo}>
            <img src={space.photo} alt="" loading="lazy" />
          </div>
          <div className={styles.body}>
            <p className={styles.num}>{num(i)}</p>
            <h3 className={styles.title}>Espace {space.name}</h3>
            <p className={styles.tagline}>{space.tagline}</p>
            <p className={styles.text}>{space.text}</p>
            <ul className={styles.items}>
              {space.items.map((item) => (
                <li key={item}>{item}</li>
              ))}
            </ul>
            <p className={styles.note}>{space.note}</p>
            <ButtonLink
              variant="secondary"
              soft
              size={44}
              block
              to={publicRoutes.features}
              className={styles.details}
            >
              Découvrir les fonctionnalités
            </ButtonLink>
          </div>
        </li>
      ))}
    </ul>
  )
}
