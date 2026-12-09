import { Link } from 'react-router'
import { scrollToSection } from '@/components/navigation/inPageSections'
import { publicRoutes } from '@/components/navigation/publicRoutes'
import { Container } from '@/components/ui/Container'
import { LEGAL_DOCUMENTS, LEGAL_EFFECTIVE_DATE, type LegalDocumentId } from './legal/documents'
import { PageIntro } from './shared/PageIntro'
import styles from './LegalPage.module.css'

/**
 * PUB-06 — Informations légales : mentions légales, confidentialité, conditions et cookies
 * (Desktop, Tablette, Mobile Web). Un même gabarit ; l'onglet du document courant est actif.
 */
export function LegalPage({ doc }: { doc: LegalDocumentId }) {
  const current = LEGAL_DOCUMENTS.find((d) => d.id === doc) ?? LEGAL_DOCUMENTS[0]

  return (
    <>
      <PageIntro
        crumb="Informations légales"
        title="Informations légales"
        lead="Transparence, confidentialité et conditions d’accès aux services."
        titleId="pub06-title"
        containerClassName={styles.inner}
      />

      <Container className={styles.inner}>
        <nav className={styles.tabs} aria-label="Documents">
          {LEGAL_DOCUMENTS.map((d) => (
            <Link
              key={d.id}
              to={d.path}
              className={`${styles.tab} ${d.id === current.id ? styles.tabActive : ''}`}
              aria-current={d.id === current.id ? 'page' : undefined}
            >
              {d.tab}
            </Link>
          ))}
        </nav>

        <div className={styles.layout}>
          <nav className={styles.toc} aria-labelledby="pub06-toc">
            <p id="pub06-toc" className={styles.tocTitle}>
              Dans ce document
            </p>
            <ol>
              {current.articles.map((article) => (
                <li key={article.id}>
                  <a
                    href={`#${article.id}`}
                    onClick={(e) => {
                      e.preventDefault()
                      scrollToSection(article.id)
                    }}
                  >
                    {article.title}
                  </a>
                </li>
              ))}
            </ol>
          </nav>

          <div className={styles.document}>
            <article aria-labelledby="pub06-document">
              <h2 id="pub06-document" className={styles.documentTitle}>
                {current.title}
              </h2>
              <p className={styles.summary}>{current.summary}</p>
              <p className={styles.date}>{LEGAL_EFFECTIVE_DATE}</p>
              {current.articles.map((article) => (
                <section key={article.id} id={article.id} className={styles.article}>
                  <h3 className={styles.articleTitle}>{article.title}</h3>
                  <p className={styles.articleBody}>{article.body}</p>
                </section>
              ))}
            </article>

            <Link to={publicRoutes.contact} className={styles.contact}>
              <span className={styles.contactTitle}>Une question sur vos données&nbsp;?</span>
              <span className={styles.contactText}>
                Contactez notre équipe pour être orienté vers le service compétent.
              </span>
              <span className={styles.contactLink}>Contacter CAMPUS CONNECT →</span>
            </Link>
          </div>
        </div>
      </Container>
    </>
  )
}
