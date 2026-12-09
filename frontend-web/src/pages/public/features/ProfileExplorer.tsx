import { useEffect, useRef, useState, type KeyboardEvent } from 'react'
import { Button, ButtonLink } from '@/components/ui/Button'
import { Icon, type IconName } from '@/components/ui/Icon'
import { PROFILES, type Feature, type Profile } from './profiles'
import styles from './ProfileExplorer.module.css'

/** Icône de chaque onglet (bibliothèque d'icônes Figma). */
const TAB_ICONS: Record<string, IconName> = {
  etudiants: 'user',
  enseignants: 'book',
  etablissements: 'home',
  entreprises: 'brief',
}

type Props = {
  /** Profil affiché (index dans PROFILES). */
  active: number
  onChange: (index: number) => void
}

/**
 * « Explorateur de profils » de PUB-02 — mise en page de la maquette fournie par le porteur
 * (2026-12-08, KNOWN_ISSUES E14) : onglets soulignés, carte du profil à gauche, liste des services à
 * droite. Textes des maquettes PUB-02 conservés ; comportements conservés :
 * - onglets : flèches, Début, Fin, fondu du panneau ;
 * - fonctionnalité : OVERLAY « Détail / <profil> / <titre> », <dialog> natif (focus piégé, Échap),
 *   focus rendu au déclencheur à la fermeture.
 */
export function ProfileExplorer({ active, onChange }: Props) {
  const [detail, setDetail] = useState<{ profile: Profile; feature: Feature } | null>(null)
  const tabs = useRef<(HTMLButtonElement | null)[]>([])
  const opener = useRef<HTMLButtonElement | null>(null)
  const profile = PROFILES[active]

  function onTabKey(event: KeyboardEvent<HTMLButtonElement>, index: number) {
    const last = PROFILES.length - 1
    let next: number | null = null
    if (event.key === 'ArrowRight') next = index === last ? 0 : index + 1
    else if (event.key === 'ArrowLeft') next = index === 0 ? last : index - 1
    else if (event.key === 'Home') next = 0
    else if (event.key === 'End') next = last
    if (next === null) return
    event.preventDefault()
    onChange(next)
    tabs.current[next]?.focus()
  }

  return (
    <div className={styles.explorer}>
      <div className={styles.tabs} role="tablist" aria-label="Profils">
        {PROFILES.map((p, i) => (
          <button
            key={p.key}
            ref={(el) => {
              tabs.current[i] = el
            }}
            type="button"
            role="tab"
            id={`profil-tab-${p.key}`}
            aria-selected={i === active}
            aria-controls={`profil-panel-${p.key}`}
            tabIndex={i === active ? 0 : -1}
            className={`${styles.tab} ${i === active ? styles.tabActive : ''}`}
            onClick={() => onChange(i)}
            onKeyDown={(e) => onTabKey(e, i)}
          >
            <Icon name={TAB_ICONS[p.key] ?? 'user'} size={20} />
            {p.tab}
          </button>
        ))}
      </div>

      <div
        key={profile.key}
        role="tabpanel"
        id={`profil-panel-${profile.key}`}
        aria-labelledby={`profil-tab-${profile.key}`}
        className={styles.panel}
      >
        <div className={styles.card}>
          <img className={styles.photo} src={profile.photo} alt="" />
          <div className={styles.cardBody}>
            <h3 className={styles.title}>{profile.title}</h3>
            <p className={styles.presentation}>{profile.presentation}</p>
            <ButtonLink variant="primary" size={48} to={profile.cta.to} className={styles.cta}>
              {profile.cta.label} <span aria-hidden="true">→</span>
            </ButtonLink>
          </div>
        </div>

        <div className={styles.services}>
          <p className={styles.servicesLabel}>SERVICES ET FONCTIONNALITÉS</p>
          <ul className={styles.list}>
            {profile.features.map((feature) => (
              <li key={feature.title}>
                <button
                  type="button"
                  className={styles.row}
                  aria-haspopup="dialog"
                  onClick={(e) => {
                    opener.current = e.currentTarget
                    setDetail({ profile, feature })
                  }}
                >
                  <span className={styles.rowIcon} aria-hidden="true">
                    <Icon name={feature.icon} size={22} />
                  </span>
                  <span className={styles.rowText}>
                    <span className={styles.rowTitle}>
                      {feature.title}
                      {feature.upcoming && <span className={styles.soon}>À venir</span>}
                    </span>
                    <span className={styles.rowDescription}>{feature.description}</span>
                  </span>
                  <span className={styles.rowArrow} aria-hidden="true">
                    →
                  </span>
                </button>
              </li>
            ))}
          </ul>
        </div>
      </div>

      <FeatureDetail
        detail={detail}
        onClose={() => {
          setDetail(null)
          // Après la fermeture effective du <dialog> (le reste de la page n'est plus inerte).
          requestAnimationFrame(() => opener.current?.focus())
        }}
      />
    </div>
  )
}

type DetailProps = {
  detail: { profile: Profile; feature: Feature } | null
  onClose: () => void
}

/** « PUB-02 / Détail fonctionnalité » (54874:15825), 342 × 368. */
function FeatureDetail({ detail, onClose }: DetailProps) {
  const dialog = useRef<HTMLDialogElement>(null)
  // Dernier contenu affiché, conservé pendant la fermeture.
  const [shown, setShown] = useState(detail)
  if (detail && detail !== shown) setShown(detail)

  useEffect(() => {
    const d = dialog.current
    if (!d) return
    if (detail) {
      if (!d.open) d.showModal()
    } else if (d.open) {
      d.close()
    }
  }, [detail])

  return (
    <dialog
      ref={dialog}
      className={styles.dialog}
      aria-labelledby="detail-fonctionnalite-titre"
      onCancel={(e) => {
        e.preventDefault()
        onClose()
      }}
    >
      {shown && (
        <div className={styles.detail}>
          <p className={styles.detailProfile}>{shown.profile.tab}</p>
          <h2 id="detail-fonctionnalite-titre" className={styles.detailTitle}>
            {shown.feature.title}
          </h2>
          <span className={styles.detailAccent} aria-hidden="true" />
          <p className={styles.detailBenefit}>{shown.feature.description}</p>
          <p className={styles.detailMeta}>
            <span className={styles.detailChannel}>{shown.feature.channel}</span>
            {shown.feature.upcoming && <span className={styles.detailAvailability}>À venir</span>}
          </p>
          <Button variant="primary" soft block className={styles.close} onClick={onClose}>
            Fermer
          </Button>
        </div>
      )}
    </dialog>
  )
}
