#!/usr/bin/env node
/**
 * Plan lisible d'un nœud d'un export NEXUS Design Exporter (lecture seule).
 *
 *   node scripts/figma-outline.mjs <nodeId> [--depth N] [--hidden] [--export <dossier>]
 *
 * Affiche, par nœud : type, nom, taille et position relative, auto-layout (direction, gap, marges,
 * alignements, dimensionnement), remplissages (hex + variable ou style lié), contours, rayons,
 * effets, texte (contenu + typographie), instances (composant + propriétés), interactions.
 * Les sous-arbres purement vectoriels sont résumés en une ligne « icône ».
 */
import { readdirSync, readFileSync, statSync, existsSync } from 'node:fs';
import { join, resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const args = process.argv.slice(2);
const opt = (name, def) => {
  const i = args.indexOf(name);
  return i >= 0 ? args[i + 1] : def;
};
const id = args.find((a, i) => !a.startsWith('--') && !['--depth', '--export'].includes(args[i - 1]));
if (!id) {
  console.error('Usage : node scripts/figma-outline.mjs <nodeId> [--depth N] [--hidden] [--export <dossier>]');
  process.exit(1);
}
const maxDepth = Number(opt('--depth', 99));
const showHidden = args.includes('--hidden');

function latestExport() {
  const base = join(ROOT, 'figma-export');
  const dirs = readdirSync(base)
    .map((n) => join(base, n))
    .filter((p) => statSync(p).isDirectory() && existsSync(join(p, 'manifest.json')))
    .sort((a, b) => statSync(b).mtimeMs - statSync(a).mtimeMs);
  if (!dirs.length) throw new Error('Aucun export décompressé dans figma-export/ (lancer scripts/figma-export-unpack.ps1).');
  return dirs[0];
}
const exportDir = opt('--export') ? resolve(opt('--export')) : latestExport();

// Variables : id → nom.
const varNames = {};
try {
  const v = JSON.parse(readFileSync(join(exportDir, 'tokens', 'variables.json'), 'utf8'));
  for (const x of v.variables || []) varNames[x.id] = x.name;
} catch {
  /* facultatif */
}

// Trouver le fichier REST qui contient le nœud.
const needle = `"id":"${id}"`;
let doc = null;
let found = null;
for (const page of readdirSync(join(exportDir, 'pages'))) {
  const restDir = join(exportDir, 'pages', page, 'rest');
  if (!existsSync(restDir)) continue;
  for (const f of readdirSync(restDir)) {
    const text = readFileSync(join(restDir, f), 'utf8');
    if (!text.includes(needle)) continue;
    doc = JSON.parse(text);
    const stack = [doc.document];
    while (stack.length && !found) {
      const n = stack.pop();
      if (n.id === id) found = n;
      else if (n.children) stack.push(...n.children);
    }
    if (found) break;
  }
  if (found) break;
}
if (!found) {
  console.error(`Nœud ${id} introuvable dans ${exportDir}`);
  process.exit(2);
}

const hex = (c, o = 1) => {
  const h = (x) => Math.round(x * 255).toString(16).padStart(2, '0').toUpperCase();
  const a = (c.a ?? 1) * o;
  return `#${h(c.r)}${h(c.g)}${h(c.b)}${a < 0.999 ? `@${Math.round(a * 100)}%` : ''}`;
};
const r1 = (x) => Math.round(x * 10) / 10;
const styleName = (sid) => (doc.styles && doc.styles[sid] ? doc.styles[sid].name : sid);
const compName = (cid) => (doc.components && doc.components[cid] ? doc.components[cid].name : cid);

function paint(p, bound) {
  if (p.visible === false) return null;
  let s;
  if (p.type === 'SOLID') s = hex(p.color, p.opacity ?? 1);
  else if (p.type === 'IMAGE') s = `image(${p.imageRef || p.imageHash}, ${p.scaleMode})`;
  else if (p.type.startsWith('GRADIENT')) {
    s = `${p.type.replace('GRADIENT_', '').toLowerCase()}-gradient(${(p.gradientStops || []).map((g) => `${hex(g.color)} ${Math.round(g.position * 100)}%`).join(', ')})`;
    if (p.gradientHandlePositions) s += ` handles=${p.gradientHandlePositions.map((h) => `${r1(h.x)},${r1(h.y)}`).join(' ')}`;
  } else s = p.type;
  const v = p.boundVariables && p.boundVariables.color ? varNames[p.boundVariables.color.id] : null;
  return v ? `${s}{${v}}` : s;
}

function isVectorOnly(n) {
  if (['VECTOR', 'BOOLEAN_OPERATION', 'STAR', 'LINE', 'ELLIPSE', 'POLYGON', 'REGULAR_POLYGON'].includes(n.type)) return true;
  if ((n.type === 'GROUP' || n.type === 'FRAME') && n.children && n.children.length && !n.layoutMode) return n.children.every(isVectorOnly);
  return false;
}

const origin = found.absoluteBoundingBox || { x: 0, y: 0 };
const out = [];

function describe(n) {
  const b = n.absoluteBoundingBox;
  const parts = [`${n.type} "${n.name}" [${n.id}]`];
  if (b) parts.push(`${r1(b.width)}×${r1(b.height)} @${r1(b.x - origin.x)},${r1(b.y - origin.y)}`);
  if (n.layoutPositioning === 'ABSOLUTE') parts.push('ABS');
  if (n.layoutSizingHorizontal || n.layoutSizingVertical) parts.push(`size=${n.layoutSizingHorizontal || '-'}/${n.layoutSizingVertical || '-'}`);
  if (n.layoutGrow) parts.push('grow');
  if (n.layoutMode && n.layoutMode !== 'NONE') {
    const pad = [n.paddingTop, n.paddingRight, n.paddingBottom, n.paddingLeft].map((x) => x || 0).join(' ');
    parts.push(`AL:${n.layoutMode === 'HORIZONTAL' ? 'row' : n.layoutMode === 'VERTICAL' ? 'col' : n.layoutMode} gap=${n.itemSpacing || 0}${n.layoutWrap === 'WRAP' ? ` wrap cgap=${n.counterAxisSpacing || 0}` : ''} pad=${pad} main=${n.primaryAxisAlignItems || 'MIN'} cross=${n.counterAxisAlignItems || 'MIN'}`);
  }
  if (n.minWidth || n.maxWidth) parts.push(`w∈[${n.minWidth || ''},${n.maxWidth || ''}]`);
  const fills = (n.fills || []).map((p) => paint(p)).filter(Boolean);
  if (fills.length) parts.push(`fill=${fills.join(' + ')}`);
  if (n.styles) for (const [k, sid] of Object.entries(n.styles)) parts.push(`style.${k}=${styleName(sid)}`);
  const strokes = (n.strokes || []).map((p) => paint(p)).filter(Boolean);
  if (strokes.length) {
    const w = n.individualStrokeWeights ? Object.values(n.individualStrokeWeights).join('/') : n.strokeWeight;
    parts.push(`stroke=${strokes.join('+')} ${w}px ${n.strokeAlign || ''}${n.strokeDashes ? ` dash=${n.strokeDashes}` : ''}`);
  }
  if (n.cornerRadius) parts.push(`r=${n.cornerRadius}`);
  else if (n.rectangleCornerRadii) parts.push(`r=${n.rectangleCornerRadii.join('/')}`);
  if (n.opacity !== undefined && n.opacity < 1) parts.push(`opacity=${r1(n.opacity)}`);
  if (n.clipsContent) parts.push('clip');
  if (n.blendMode && !['PASS_THROUGH', 'NORMAL'].includes(n.blendMode)) parts.push(`blend=${n.blendMode}`);
  for (const e of n.effects || []) {
    if (e.visible === false) continue;
    if (e.type.includes('SHADOW')) parts.push(`${e.type === 'INNER_SHADOW' ? 'inset ' : ''}shadow(${r1(e.offset.x)} ${r1(e.offset.y)} ${r1(e.radius)} ${r1(e.spread || 0)} ${hex(e.color)})`);
    else parts.push(`${e.type.toLowerCase()}(${r1(e.radius)})`);
  }
  if (n.rotation) parts.push(`rot=${r1((n.rotation * 180) / Math.PI)}°`);
  if (n.type === 'INSTANCE') {
    parts.push(`→ ${compName(n.componentId)}`);
    if (n.componentProperties) {
      const props = Object.entries(n.componentProperties).map(([k, v]) => `${k.split('#')[0]}=${JSON.stringify(v.value)}`);
      if (props.length) parts.push(`{${props.join(', ')}}`);
    }
  }
  if (n.type === 'TEXT') {
    const s = n.style || {};
    parts.push(`font=${s.fontFamily} ${s.fontWeight} ${s.fontSize}/${s.lineHeightPx ? r1(s.lineHeightPx) : 'auto'}${s.letterSpacing ? ` ls=${r1(s.letterSpacing)}` : ''}${s.textAlignHorizontal && s.textAlignHorizontal !== 'LEFT' ? ` ${s.textAlignHorizontal}` : ''}${s.textCase ? ` ${s.textCase}` : ''}${s.textDecoration ? ` ${s.textDecoration}` : ''}${s.textAutoResize ? ` auto=${s.textAutoResize}` : ''}`);
    if (n.characterStyleOverrides && n.characterStyleOverrides.some((x) => x) && n.styleOverrideTable) {
      const ov = Object.values(n.styleOverrideTable).map((o) => [o.fontWeight, o.fills && o.fills[0] && paint(o.fills[0])].filter(Boolean).join(' ')).filter(Boolean);
      if (ov.length) parts.push(`overrides(${ov.join(' | ')})`);
    }
    parts.push(`"${n.characters.replace(/\n/g, '⏎')}"`);
  }
  for (const it of n.interactions || []) {
    const acts = (it.actions || []).filter(Boolean).map((a) => {
      if (a.type === 'NODE') return `${a.navigation || 'NAVIGATE'}→${a.destinationId}${a.transition ? ` (${a.transition.type}${a.transition.duration ? ` ${Math.round(a.transition.duration * 1000)}ms` : ''}${a.transition.easing ? ` ${a.transition.easing.type}` : ''})` : ''}`;
      if (a.type === 'URL') return `URL ${a.url}`;
      return a.type;
    });
    parts.push(`on ${it.trigger && it.trigger.type}: ${acts.join(', ')}`);
  }
  return parts.join('  ');
}

function walk(n, depth) {
  if (n.visible === false && !showHidden) return;
  const pad = '  '.repeat(depth);
  const hidden = n.visible === false ? '(caché) ' : '';
  if (depth > 0 && isVectorOnly(n) && n.children) {
    const b = n.absoluteBoundingBox;
    out.push(`${pad}${hidden}ICÔNE "${n.name}" [${n.id}] ${b ? `${r1(b.width)}×${r1(b.height)} @${r1(b.x - origin.x)},${r1(b.y - origin.y)}` : ''} fill=${[...new Set(n.children.flatMap((c) => (c.fills || []).map((p) => paint(p)).filter(Boolean)))].join(',')}`);
    return;
  }
  out.push(pad + hidden + describe(n));
  if (n.children && depth < maxDepth) for (const c of n.children) walk(c, depth + 1);
}

walk(found, 0);
console.log(out.join('\n'));
