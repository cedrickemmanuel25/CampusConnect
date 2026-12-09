import { Link } from 'react-router'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { Container } from '@/components/ui/Container'
import styles from './PageIntro.module.css'

type Props = {
  /** Dernier élément du fil d'Ariane (« Accueil / … »). */
  crumb: string
  title: string
  lead: string
  titleId: string
  /** Classe du conteneur (PUB-06 resserre la largeur à 1216 sur Desktop). */
  containerClassName?: string
}

/**
 * Bandeau d'introduction Porcelain : fil d'Ariane, accent Solar, titre et introduction.
 * Maquette : « Présentation du centre juridique » (PUB-06) ; repris par la page « À propos ».
 */
export function PageIntro({ crumb, title, lead, titleId, containerClassName }: Props) {
  return (
    <section className={styles.intro} aria-labelledby={titleId}>
      <Container className={containerClassName}>
        <nav aria-label="Fil d’Ariane" className={styles.breadcrumb}>
          <Link to={publicRoutes.home}>Accueil</Link>
          <span aria-hidden="true">/</span>
          <span aria-current="page">{crumb}</span>
        </nav>
        <span className={styles.accent} aria-hidden="true" />
        <h1 id={titleId} className={styles.title}>
          {title}
        </h1>
        <p className={styles.lead}>{lead}</p>
      </Container>
    </section>
  )
}
