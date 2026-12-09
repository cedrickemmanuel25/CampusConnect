import { useId, useState, type ReactNode } from 'react'
import styles from './Accordion.module.css'

export type AccordionItem = { question: string; answer: ReactNode }

type Props = {
  items: AccordionItem[]
  /** Numérotation « 01 », « 02 »… devant chaque question (maquettes PUB-01). */
  numbered?: boolean
  className?: string
}

/**
 * Accordéon à une seule réponse ouverte (« Clear Answers / * », propriété Question = Aucune, 1…n).
 * Ouverture / fermeture : SMART_ANIMATE 280 ms EASE_IN_AND_OUT. Boutons avec aria-expanded.
 */
export function Accordion({ items, numbered = true, className }: Props) {
  const [open, setOpen] = useState<number | null>(null)
  const baseId = useId()

  return (
    <div className={[styles.accordion, className].filter(Boolean).join(' ')}>
      {items.map((item, i) => {
        const expanded = open === i
        const panelId = `${baseId}-panel-${i}`
        const buttonId = `${baseId}-button-${i}`
        return (
          <div key={item.question} className={styles.item}>
            <h3 className={styles.heading}>
              <button
                id={buttonId}
                type="button"
                className={styles.trigger}
                aria-expanded={expanded}
                aria-controls={panelId}
                onClick={() => setOpen(expanded ? null : i)}
              >
                {numbered && <span className={styles.num}>{String(i + 1).padStart(2, '0')}</span>}
                <span className={styles.question}>{item.question}</span>
                <span className={styles.sign} aria-hidden="true">
                  {expanded ? '−' : '+'}
                </span>
              </button>
            </h3>
            <div
              id={panelId}
              role="region"
              aria-labelledby={buttonId}
              className={`${styles.panel} ${expanded ? styles.panelOpen : ''}`}
              inert={!expanded}
            >
              <div className={styles.panelInner}>
                <div className={`${styles.answer} ${numbered ? styles.answerIndented : ''}`}>
                  {item.answer}
                </div>
              </div>
            </div>
          </div>
        )
      })}
    </div>
  )
}
