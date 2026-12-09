import { useRef, useState, type FocusEvent, type KeyboardEvent } from 'react'
import { Link } from 'react-router'
import {
  HELP_ENTRIES,
  HELP_TOPICS,
  POPULAR_IDS,
  SUGGESTIONS,
  searchHelp,
  topicOf,
  type HelpEntry,
  type HelpTopicId,
} from './faq'
import styles from './HelpSearch.module.css'

const POPULAR = POPULAR_IDS.map((id) => HELP_ENTRIES.find((e) => e.id === id)).filter(
  (e): e is HelpEntry => e !== undefined,
)

type View = 'home' | 'suggestions' | 'results' | 'empty' | 'answer'

/**
 * PUB-05 — « Recherche interactive P05-H ». Vues de la maquette : Accueil (recherches populaires),
 * Recherche (suggestions), sujet (Connexion, Rattachement…), Aucun résultat et Réponse 1 à 10.
 * La saisie libre filtre réellement les questions publiques (question, réponse et catégorie).
 */
export function HelpSearch({ id }: { id?: string }) {
  const [query, setQuery] = useState('')
  const [topic, setTopic] = useState<HelpTopicId | null>(null)
  const [answerId, setAnswerId] = useState<string | null>(null)
  const [suggestOpen, setSuggestOpen] = useState(false)
  const root = useRef<HTMLDivElement>(null)
  const input = useRef<HTMLInputElement>(null)

  const results = topic ? HELP_ENTRIES.filter((e) => e.topic === topic) : searchHelp(query)
  const answer = answerId ? HELP_ENTRIES.find((e) => e.id === answerId) : undefined
  const hasSearch = topic !== null || query.trim() !== ''

  const view: View = answer
    ? 'answer'
    : hasSearch
      ? results.length > 0
        ? 'results'
        : 'empty'
      : suggestOpen
        ? 'suggestions'
        : 'home'

  // Puce active : sujet choisi, ou sujet de la réponse ouverte.
  const activeTopic = topic ?? answer?.topic ?? null

  const focusSoon = (selector: string) =>
    requestAnimationFrame(() => root.current?.querySelector<HTMLElement>(selector)?.focus())

  const chooseTopic = (next: HelpTopicId) => {
    setTopic(next)
    setQuery(topicOf(next).chip)
    setAnswerId(null)
    setSuggestOpen(false)
  }

  const reset = () => {
    setQuery('')
    setTopic(null)
    setAnswerId(null)
    setSuggestOpen(false)
    input.current?.focus()
  }

  const openAnswer = (entry: HelpEntry, fromPopular: boolean) => {
    // Depuis les recherches populaires, la maquette affiche la réponse dans son sujet (Saisie = sujet).
    if (fromPopular) chooseTopic(entry.topic)
    setAnswerId(entry.id)
    setSuggestOpen(false)
    focusSoon('[data-answer-title]')
  }

  const backToResults = () => {
    const opened = answerId
    setAnswerId(null)
    focusSoon(`[data-entry="${opened}"]`)
  }

  const onKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'Escape') {
      e.preventDefault()
      if (answer) setAnswerId(null)
      else if (hasSearch) reset()
      else setSuggestOpen(false)
      return
    }
    if (e.key === 'Enter') {
      e.preventDefault()
      return
    }
    if (e.key !== 'Tab' && e.key !== 'Shift' && !hasSearch) setSuggestOpen(true)
  }

  const onBlur = (e: FocusEvent<HTMLDivElement>) => {
    if (!root.current?.contains(e.relatedTarget as Node | null)) setSuggestOpen(false)
  }

  const clearLabel =
    hasSearch || answer
      ? 'Effacer la recherche'
      : suggestOpen
        ? 'Fermer les suggestions'
        : 'Afficher les suggestions'

  return (
    <div ref={root} id={id} className={styles.block} role="search" onBlur={onBlur}>
      <div className={styles.box}>
        <div className={styles.searchRow}>
          <span className={styles.searchIcon} aria-hidden="true">
            ⌕
          </span>
          <input
            ref={input}
            type="search"
            className={styles.input}
            placeholder="Rechercher une question…"
            aria-label="Rechercher une question"
            autoComplete="off"
            value={query}
            onChange={(e) => {
              setQuery(e.target.value)
              setTopic(null)
              setAnswerId(null)
              setSuggestOpen(true)
            }}
            onClick={() => setSuggestOpen(true)}
            onKeyDown={onKeyDown}
          />
          <button
            type="button"
            className={styles.clear}
            aria-label={clearLabel}
            onClick={() => {
              if (hasSearch || answer) reset()
              else {
                setSuggestOpen(!suggestOpen)
                input.current?.focus()
              }
            }}
          >
            <span aria-hidden="true">{hasSearch || answer ? '×' : '↵'}</span>
          </button>
        </div>
        <div className={styles.separator} />

        <div className={styles.panel} key={view === 'answer' ? `answer-${answerId}` : view}>
          {view === 'home' && (
            <>
              <p className={styles.label}>Recherches populaires</p>
              <ResultList entries={POPULAR} onOpen={(e) => openAnswer(e, true)} />
            </>
          )}

          {view === 'suggestions' && (
            <>
              <p className={styles.label}>Suggestions de recherche</p>
              <ul className={styles.suggestions}>
                {SUGGESTIONS.map((s) => (
                  <li key={s.label}>
                    <button
                      type="button"
                      className={styles.suggestion}
                      // Garde le focus dans la saisie : la liste ne se ferme pas avant le clic.
                      onMouseDown={(e) => e.preventDefault()}
                      onClick={() => {
                        if (s.topic) chooseTopic(s.topic)
                        else {
                          setQuery(s.label)
                          setTopic(null)
                          setSuggestOpen(false)
                        }
                      }}
                    >
                      <span>{s.label}</span>
                      <span className={styles.arrow} aria-hidden="true">
                        ↗
                      </span>
                    </button>
                  </li>
                ))}
              </ul>
            </>
          )}

          {view === 'results' && (
            <>
              <p className={styles.label} aria-live="polite">
                {results.length} {results.length > 1 ? 'résultats' : 'résultat'}
                {topic ? ` · ${topicOf(topic).category}` : ''}
              </p>
              <ResultList entries={results} onOpen={(e) => openAnswer(e, false)} />
              <button type="button" className={styles.reset} onClick={reset}>
                ← Toutes les recherches
              </button>
            </>
          )}

          {view === 'empty' && (
            <div className={styles.empty}>
              <p className={styles.emptyTitle} aria-live="polite">
                Aucune question trouvée
              </p>
              <p className={styles.emptyText}>
                Essayez un autre mot-clé ou consultez les sujets d’aide.
              </p>
              <button type="button" className={styles.emptyReset} onClick={reset}>
                Effacer la recherche
              </button>
            </div>
          )}

          {view === 'answer' && answer && (
            <article className={styles.answer}>
              <p className={styles.category}>{topicOf(answer.topic).category}</p>
              <button type="button" className={styles.back} onClick={backToResults}>
                ← Retour aux résultats
              </button>
              <h2 className={styles.question} tabIndex={-1} data-answer-title>
                {answer.question}
              </h2>
              <p className={styles.answerText}>{answer.answer}</p>
              <Link to={answer.link.to} className={styles.answerLink}>
                {answer.link.label}
              </Link>
            </article>
          )}
        </div>
      </div>

      <ul className={styles.topics} aria-label="Sujets d’aide">
        {HELP_TOPICS.map((t) => (
          <li key={t.id}>
            <button
              type="button"
              className={`${styles.topic} ${activeTopic === t.id ? styles.topicActive : ''}`}
              aria-pressed={activeTopic === t.id}
              onClick={() => chooseTopic(t.id)}
            >
              {t.chip}
            </button>
          </li>
        ))}
      </ul>
    </div>
  )
}

function ResultList({
  entries,
  onOpen,
}: {
  entries: HelpEntry[]
  onOpen: (entry: HelpEntry) => void
}) {
  return (
    <ul className={styles.results}>
      {entries.map((entry) => (
        <li key={entry.id}>
          <button
            type="button"
            className={styles.result}
            data-entry={entry.id}
            onClick={() => onOpen(entry)}
          >
            <span className={styles.mark} aria-hidden="true">
              ?
            </span>
            <span className={styles.resultText}>
              <span className={styles.resultQuestion}>{entry.question}</span>
              <span className={styles.resultTheme}>{topicOf(entry.topic).category}</span>
            </span>
            <span className={styles.arrow} aria-hidden="true">
              ↗
            </span>
          </button>
        </li>
      ))}
    </ul>
  )
}
