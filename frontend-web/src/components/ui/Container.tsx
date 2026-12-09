import type { HTMLAttributes } from 'react'
import styles from './Container.module.css'

/** Conteneur centré aux largeurs des maquettes PUB (1280 / 688 / 342). */
export function Container({ className, ...rest }: HTMLAttributes<HTMLDivElement>) {
  return <div className={[styles.container, className].filter(Boolean).join(' ')} {...rest} />
}
