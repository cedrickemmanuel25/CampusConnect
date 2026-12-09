import { byFigmaId, type IllustrationSet } from './illustrations'

/** Illustration composée exportée en SVG, une source par format (voir illustrations.ts). */
export function Illustration({ set, className }: { set: IllustrationSet; className?: string }) {
  const desktop = byFigmaId(set.desktop.id)
  const tablet = byFigmaId(set.tablet.id)
  const mobile = byFigmaId(set.mobile.id)
  if (!desktop) return null
  return (
    <picture className={className}>
      {mobile && (
        <source
          media="(max-width: 767px)"
          srcSet={mobile}
          width={set.mobile.width}
          height={set.mobile.height}
        />
      )}
      {tablet && (
        <source
          media="(max-width: 1023px)"
          srcSet={tablet}
          width={set.tablet.width}
          height={set.tablet.height}
        />
      )}
      <img
        src={desktop}
        alt=""
        width={set.desktop.width}
        height={set.desktop.height}
        loading="lazy"
        decoding="async"
      />
    </picture>
  )
}
