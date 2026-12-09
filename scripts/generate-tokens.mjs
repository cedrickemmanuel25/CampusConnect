#!/usr/bin/env node
// Génère les tokens NEXUS pour le Web (CSS) et Flutter (Dart) à partir de design-tokens/tokens.json.
// Usage : node scripts/generate-tokens.mjs   (ou scripts\generate-tokens.ps1)
// Ne pas modifier les fichiers générés à la main : modifier tokens.json puis relancer.
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const tokens = JSON.parse(readFileSync(join(root, 'design-tokens', 'tokens.json'), 'utf8'))
const banner = 'GÉNÉRÉ par scripts/generate-tokens.mjs depuis design-tokens/tokens.json — ne pas modifier à la main.'

const kebab = (s) => s.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase()
const camel = (parts) => parts.map((p, i) => (i === 0 ? p : p[0].toUpperCase() + p.slice(1))).join('')
const hexToRgb = (hex) => {
  const h = hex.replace('#', '')
  return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16))
}
const cssShadow = (s) => {
  const [r, g, b] = hexToRgb(s.color)
  return `${s.x}px ${s.y}px ${s.blur}px ${s.spread}px rgb(${r} ${g} ${b} / ${s.opacity})`
}

// ---------- CSS ----------
const css = [`/* ${banner} */`, ':root {']
for (const [group, entries] of Object.entries(tokens.color))
  for (const [name, t] of Object.entries(entries))
    css.push(`  --cc-color-${kebab(group)}-${kebab(name)}: ${t.value};`)
const fam = tokens.font.family
css.push(`  --cc-font-display: '${fam.display.value} Variable', '${fam.display.value}', system-ui, sans-serif;`)
css.push(`  --cc-font-body: '${fam.body.value} Variable', '${fam.body.value}', system-ui, sans-serif;`)
for (const [name, s] of Object.entries(tokens.font.style)) {
  css.push(`  --cc-text-${name}-size: ${s.size / 16}rem;`)
  css.push(`  --cc-text-${name}-weight: ${s.weight};`)
  css.push(`  --cc-text-${name}-family: var(--cc-font-${s.family});`)
}
for (const [k, t] of Object.entries(tokens.font.size ?? {})) css.push(`  --cc-font-size-${k}: ${t.value / 16}rem;`)
for (const [k, t] of Object.entries(tokens.font.lineHeight ?? {})) css.push(`  --cc-line-height-${kebab(k)}: ${t.value};`)
for (const [k, v] of Object.entries(tokens.space.scale)) css.push(`  --cc-space-${k}: ${v}px;`)
for (const [k, t] of Object.entries(tokens.space.observed ?? {})) css.push(`  --cc-space-${k}: ${t.value}px;`)
for (const [k, t] of Object.entries(tokens.radius)) css.push(`  --cc-radius-${k}: ${t.value}px;`)
for (const [k, t] of Object.entries(tokens.borderWidth)) css.push(`  --cc-border-${k}: ${t.value}px;`)
for (const [k, t] of Object.entries(tokens.shadow)) css.push(`  --cc-shadow-${kebab(k)}: ${cssShadow(t)};`)
for (const [k, t] of Object.entries(tokens.motion.duration)) css.push(`  --cc-duration-${k}: ${t.value}ms;`)
for (const [k, t] of Object.entries(tokens.motion.easing))
  css.push(`  --cc-easing-${kebab(k)}: cubic-bezier(${t.value.join(', ')});`)
for (const [k, t] of Object.entries(tokens.layout.web)) css.push(`  --cc-layout-${kebab(k)}: ${t.value}px;`)
css.push('}')
css.push('')
css.push('/* Breakpoints (les media queries CSS ne lisent pas les variables : valeurs exposées pour référence/JS) */')
css.push(':root {')
for (const [k, t] of Object.entries(tokens.breakpoint.media)) css.push(`  --cc-bp-${k}: ${t.value}px; /* ${t.status} */`)
for (const [k, t] of Object.entries(tokens.breakpoint.public)) css.push(`  --cc-bp-public-${kebab(k)}: ${t.value}px;`)
css.push('}')
css.push('')
css.push('@media (prefers-reduced-motion: reduce) {')
css.push('  :root {')
for (const k of Object.keys(tokens.motion.duration)) css.push(`    --cc-duration-${k}: 0ms;`)
css.push('  }')
css.push('}')
const cssOut = join(root, 'frontend-web', 'src', 'styles', 'tokens.css')
mkdirSync(dirname(cssOut), { recursive: true })
writeFileSync(cssOut, css.join('\n') + '\n')

// ---------- TS (breakpoints utilisables en JS) ----------
const ts = [`// ${banner}`, 'export const breakpoints = {']
for (const [k, t] of Object.entries(tokens.breakpoint.media)) ts.push(`  ${k}: ${t.value},`)
ts.push('} as const', '', 'export const publicFrames = {')
for (const [k, t] of Object.entries(tokens.breakpoint.public)) ts.push(`  ${k}: ${t.value},`)
ts.push('} as const', '')
writeFileSync(join(root, 'frontend-web', 'src', 'styles', 'tokens.ts'), ts.join('\n'))

// ---------- Dart ----------
const dartHex = (hex) => `Color(0xFF${hex.replace('#', '').toUpperCase()})`
const dart = [
  `// ${banner}`,
  '// ignore_for_file: constant_identifier_names',
  "import 'package:flutter/widgets.dart';",
  '',
  '/// Couleurs NEXUS (statut de chaque valeur : voir design-tokens/tokens.json).',
  'abstract final class NexusColors {',
]
for (const [group, entries] of Object.entries(tokens.color))
  for (const [name, t] of Object.entries(entries))
    dart.push(`  /// ${t.status}${t.figma ? ` — Figma ${t.figma}` : ''}${t.note ? ` — ${t.note}` : ''}`,
      `  static const ${camel([group, name])} = ${dartHex(t.value)};`)
dart.push('}', '', 'abstract final class NexusFonts {')
dart.push(`  static const display = '${fam.display.value}';`, `  static const body = '${fam.body.value}';`, '}', '')
dart.push('/// Styles de texte déclarés dans Figma (5 styles).', 'abstract final class NexusTextStyles {')
const w = (n) => `FontWeight.w${n}`
for (const [name, s] of Object.entries(tokens.font.style))
  dart.push(`  static const ${name} = TextStyle(fontFamily: NexusFonts.${s.family}, fontSize: ${s.size}, fontWeight: ${w(s.weight)}, fontVariations: [FontVariation('wght', ${s.weight})], letterSpacing: ${s.letterSpacing});`)
dart.push('}', '', '/// Tailles de police mesurées (statut observed, maquettes PUB Web).', 'abstract final class NexusFontSizes {')
for (const [k, t] of Object.entries(tokens.font.size ?? {})) dart.push(`  static const double s${k.replace('-', '_')} = ${t.value};`)
for (const [k, t] of Object.entries(tokens.font.lineHeight ?? {})) dart.push(`  /// Interligne relatif (${t.status}).`, `  static const double lineHeight${k[0].toUpperCase()}${k.slice(1)} = ${t.value};`)
dart.push('}', '', 'abstract final class NexusSpace {')
for (const [k, v] of Object.entries(tokens.space.scale)) dart.push(`  static const double s${k} = ${v};`)
for (const [k, t] of Object.entries(tokens.space.observed ?? {})) dart.push(`  static const double s${k.replace('-', '_')} = ${t.value};`)
dart.push('}', '', 'abstract final class NexusRadius {')
for (const [k, t] of Object.entries(tokens.radius)) dart.push(`  static const double ${k} = ${t.value};`)
dart.push('}', '', 'abstract final class NexusShadows {')
for (const [k, t] of Object.entries(tokens.shadow)) {
  const a = Math.round(t.opacity * 255).toString(16).padStart(2, '0').toUpperCase()
  dart.push(`  static const ${k} = [BoxShadow(color: Color(0x${a}${t.color.replace('#', '').toUpperCase()}), offset: Offset(${t.x}, ${t.y}), blurRadius: ${t.blur}, spreadRadius: ${t.spread})];`)
}
dart.push('}', '', 'abstract final class NexusDurations {')
for (const [k, t] of Object.entries(tokens.motion.duration)) dart.push(`  static const ${k} = Duration(milliseconds: ${t.value});`)
dart.push('}', '', 'abstract final class NexusCurves {')
for (const [k, t] of Object.entries(tokens.motion.easing)) dart.push(`  static const ${k} = Cubic(${t.value.join(', ')});`)
dart.push('}', '', 'abstract final class NexusLayout {')
for (const [k, t] of Object.entries(tokens.layout.mobile)) dart.push(`  static const double ${k} = ${t.value};`)
dart.push('}', '')
const dartOut = join(root, 'mobile', 'lib', 'core', 'theme', 'nexus_tokens.g.dart')
mkdirSync(dirname(dartOut), { recursive: true })
writeFileSync(dartOut, dart.join('\n'))

console.log('Tokens générés :')
console.log('  ' + cssOut)
console.log('  ' + join(root, 'frontend-web', 'src', 'styles', 'tokens.ts'))
console.log('  ' + dartOut)
