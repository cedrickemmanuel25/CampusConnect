import type { ReactNode } from 'react'
import styles from './SectionHeading.module.css'

/** Surtitre des sections PUB : barre « Accent Solar » + libellé en capitales Brand/Cobalt. */
export function Eyebrow({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <p className={[styles.eyebrow, className].filter(Boolean).join(' ')}>
      <span className={styles.bar} aria-hidden="true" />
      {children}
    </p>
  )
}
