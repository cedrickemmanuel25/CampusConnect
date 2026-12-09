import type { ComponentPropsWithRef, ReactNode } from 'react'
import { Link, type LinkProps } from 'react-router'
import styles from './Button.module.css'

/**
 * Boutons des maquettes PUB :
 * - primary   : fond Brand/Cobalt, texte blanc ;
 * - secondary : fond Surface/White, contour Border/Subtle, texte Brand/Cobalt ;
 * - ghost     : sans fond (liens de l'en-tête public).
 * Hauteurs relevées : 48, 46, 44, 42, 40 px. Rayon 8 px (7 px pour les boutons de fin de section).
 */
export type ButtonVariant = 'primary' | 'secondary' | 'ghost'
export type ButtonSize = 48 | 46 | 44 | 42 | 40

type Common = {
  variant?: ButtonVariant
  size?: ButtonSize
  /** Rayon 7 px (boutons « ENDGO » de fin de section). */
  soft?: boolean
  /** Occupe toute la largeur disponible. */
  block?: boolean
  className?: string
  children: ReactNode
}

function classes({
  variant = 'secondary',
  size = 48,
  soft,
  block,
  className,
}: Omit<Common, 'children'>): string {
  return [
    styles.button,
    styles[variant],
    styles[`h${size}`],
    soft && styles.soft,
    block && styles.block,
    className,
  ]
    .filter(Boolean)
    .join(' ')
}

export function ButtonLink({
  variant,
  size,
  soft,
  block,
  className,
  children,
  ...rest
}: Common & LinkProps) {
  return (
    <Link className={classes({ variant, size, soft, block, className })} {...rest}>
      {children}
    </Link>
  )
}

export function Button({
  variant,
  size,
  soft,
  block,
  className,
  children,
  type = 'button',
  ...rest
}: Common & Omit<ComponentPropsWithRef<'button'>, 'children'>) {
  return (
    <button type={type} className={classes({ variant, size, soft, block, className })} {...rest}>
      {children}
    </button>
  )
}
