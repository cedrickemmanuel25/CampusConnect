import { Link } from 'react-router'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { Container } from '@/components/ui/Container'
import { HelpSearch } from './help/HelpSearch'
import styles from './HelpPage.module.css'

/** PUB-05 — Aide publique / FAQ (Desktop, Tablette, Mobile Web). */
export function HelpPage() {
  return (
    <>
      <section className={styles.intro} aria-labelledby="pub05-title">
        <Container>
          <span className={styles.accent} aria-hidden="true" />
          <h1 id="pub05-title" className={styles.title}>
            Que recherchez-vous ?
          </h1>
          <p className={styles.lead}>Toutes les réponses pour avancer avec Campus Connect.</p>
        </Container>
      </section>

      <div className={styles.searchWrap}>
        <HelpSearch id="aide" />
      </div>

      <section className={styles.more} aria-label="Besoin d’aide supplémentaire ?">
        <Container>
          <p className={styles.moreText}>Vous ne trouvez pas votre réponse ?</p>
          <Link to={publicRoutes.contact} className={styles.moreLink}>
            Contactez notre équipe →
          </Link>
        </Container>
      </section>
    </>
  )
}
