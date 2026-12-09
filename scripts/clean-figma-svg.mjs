#!/usr/bin/env node
// Nettoie les SVG d'illustrations exportés par Figma (MCP) SANS modifier le dessin :
//   1. supprime le <rect fill="#F5F5F5"> de fond ajouté par l'export ;
//   2. supprime les 2 <path> de fond et de bordure de la *section Figma parente* (coordonnées
//      négatives, hors cadre) qui précèdent le groupe de l'illustration.
// Entrée : design-assets/illustrations/*.svg (originaux conservés)
// Sortie : design-assets/illustrations/clean/*.svg
import { readFileSync, writeFileSync, readdirSync, mkdirSync } from 'node:fs'
import { join, resolve, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const src = join(root, 'design-assets', 'illustrations')
const out = join(src, 'clean')
mkdirSync(out, { recursive: true })

let failures = 0
for (const file of readdirSync(src).filter((f) => f.endsWith('.svg'))) {
  let svg = readFileSync(join(src, file), 'utf8')
  const before = svg.length
  // 1. Fond d'export
  svg = svg.replace(/\n?<rect width="\d+(?:\.\d+)?" height="\d+(?:\.\d+)?" fill="#F5F5F5"\/>/, '')
  // 2. Fond + bordure de la section parente : les deux premiers <path> du premier <g>
  const re = /(<g id="[^"]*">)\s*<path d="M-[^"]*"[^>]*\/>\s*<path d="M-[^"]*"[^>]*\/>/
  if (!re.test(svg)) {
    console.error(`[!] ${file} : motif de section non trouvé, fichier ignoré`)
    failures++
    continue
  }
  svg = svg.replace(re, '$1')
  writeFileSync(join(out, file), svg)
  console.log(`[OK] ${file} : ${before} → ${svg.length} octets`)
}
process.exit(failures ? 1 : 0)
