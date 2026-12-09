/**
 * Interface du plugin : reçoit les fichiers produits par le bac à sable et les assemble en ZIP
 * au fil de l'eau (fflate, sans réseau), puis propose l'enregistrement de l'archive.
 */
import { Zip, ZipDeflate, ZipPassThrough, strToU8 } from 'fflate';

type Msg =
  | { type: 'pages'; fileName: string; pages: { id: string; name: string }[] }
  | { type: 'file'; path: string; data: Uint8Array | string; compress: boolean }
  | { type: 'progress'; label: string; done: number; total: number }
  | { type: 'log'; level: string; text: string }
  | { type: 'done'; warnings: number }
  | { type: 'error'; message: string };

const $ = <T extends HTMLElement>(id: string) => document.getElementById(id) as T;
const post = (msg: unknown) => parent.postMessage({ pluginMessage: msg }, '*');

let fileName = 'figma';
let zip: Zip | null = null;
let chunks: Uint8Array[] = [];
let files = 0;
let bytes = 0;
let archiveName = '';

function log(text: string, warn = false): void {
  const line = document.createElement('div');
  if (warn) line.className = 'warn';
  line.textContent = text;
  $('log').appendChild(line);
  $('log').scrollTop = $('log').scrollHeight;
}

function slug(value: string): string {
  return value.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9]+/g, '-').replace(/^-+|-+$/g, '').toLowerCase() || 'figma';
}

function busy(on: boolean): void {
  $<HTMLButtonElement>('start').disabled = on;
  $<HTMLButtonElement>('startSvg').disabled = on;
  $<HTMLButtonElement>('cancel').disabled = !on;
}

function addFile(path: string, data: Uint8Array, compress: boolean): void {
  if (!zip) return;
  const entry = compress ? new ZipDeflate(path, { level: 6 }) : new ZipPassThrough(path);
  zip.add(entry);
  entry.push(data, true);
  files += 1;
  bytes += data.length;
}

const README = `# Export NEXUS Design Exporter

Archive produite par le plugin local (lecture seule) à partir du fichier Figma.

| Chemin | Contenu |
|---|---|
| manifest.json | Fichier, date, options, compteurs, avertissements |
| tokens/variables.json | Collections, modes et variables (valeurs par mode, alias, portées, codeSyntax) |
| tokens/styles.json | Styles de couleur, texte, effet, grille, animation |
| pages/NN-page/rest/*.json | Arbre complet JSON_REST_V1 de chaque nœud de premier niveau (positions, dimensions, contraintes, auto-layout, styles, interactions REST) |
| pages/NN-page/screens/**.png | Rendu de chaque écran / état (référence visuelle — ne jamais intégrer comme interface) |
| prototype/reactions.json | Réactions complètes (déclencheurs, actions, transitions, conditions, variables) |
| prototype/graph.json | Liens de navigation : source → destination, type (NAVIGATE, OVERLAY, SWAP, SCROLL_TO, CHANGE_TO), transition |
| prototype/frames.json | Défilement, éléments fixes, réglages de superposition (modales), destinations |
| prototype/flows.json | Points de départ des prototypes |
| motion/node-animations.json | Animations par nœud (styles d'animation, pistes d'images clés) |
| components/*.json | Jeux de composants, variantes, propriétés, instances et surcharges |
| components/png/** | Rendu de chaque variante |
| assets/images/* | Images sources (remplissages) ; usages dans assets/images-usage.json |
| assets/svg/* | Icônes et illustrations vectorielles ; correspondances dans assets/svg-index.json |
| index/*.json | Index plat des nœuds, des pages et des écrans |
`;

const README_SVG = `# Export NEXUS Design Exporter — calques en SVG

Illustrations composées exportées en SVG vectoriel (texte vectorisé, images intégrées), à partir des
calques dont le nom commence par l'un des préfixes listés dans manifest.json.

| Chemin | Contenu |
|---|---|
| manifest.json | Fichier, date, préfixes, compteurs, avertissements |
| illustrations/*.svg | Un fichier par calque retenu |
| illustrations/index.json | Identifiant, nom, page, chemin, écran parent, dimensions, fichier |
`;

let mode: 'full' | 'svg' = 'full';

function finish(): void {
  if (!zip) return;
  addFile('LISEZMOI.md', strToU8(mode === 'svg' ? README_SVG : README), true);
  zip.end();
}

function download(): void {
  const blob = new Blob(chunks as BlobPart[], { type: 'application/zip' });
  chunks = [];
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = archiveName;
  document.body.appendChild(a);
  a.click();
  a.remove();
  $('status').textContent = `Archive prête : ${archiveName} (${files} fichiers, ${(blob.size / 1048576).toFixed(1)} Mo). Enregistrez-la dans le dossier figma-export/ du projet.`;
  busy(false);
}

window.onmessage = (event: MessageEvent) => {
  const msg = event.data.pluginMessage as Msg | undefined;
  if (!msg) return;
  switch (msg.type) {
    case 'pages': {
      fileName = msg.fileName;
      $('file').textContent = `${msg.fileName} — lecture seule, aucune modification du fichier.`;
      $('pages').innerHTML = '';
      $('pages').classList.remove('muted');
      for (const p of msg.pages) {
        const label = document.createElement('label');
        const box = document.createElement('input');
        box.type = 'checkbox';
        box.checked = true;
        box.value = p.id;
        box.className = 'page';
        label.append(box, document.createTextNode(p.name));
        $('pages').appendChild(label);
      }
      $<HTMLButtonElement>('start').disabled = false;
      $<HTMLButtonElement>('startSvg').disabled = false;
      break;
    }
    case 'file':
      addFile(msg.path, typeof msg.data === 'string' ? strToU8(msg.data) : msg.data, msg.compress);
      break;
    case 'progress':
      $('status').textContent = `${msg.label} — ${msg.done}/${msg.total} · ${files} fichiers, ${(bytes / 1048576).toFixed(1)} Mo`;
      $<HTMLProgressElement>('bar').max = Math.max(1, msg.total);
      $<HTMLProgressElement>('bar').value = msg.done;
      break;
    case 'log':
      log(msg.text, msg.level === 'warn');
      break;
    case 'done':
      log(`Terminé — ${msg.warnings} avertissement(s), détail dans manifest.json.`);
      $('status').textContent = 'Compression de l’archive…';
      finish();
      break;
    case 'error':
      zip = null;
      chunks = [];
      busy(false);
      $('status').textContent = msg.message === 'CANCELLED' ? 'Export annulé.' : `Erreur : ${msg.message}`;
      log(msg.message, true);
      break;
  }
};

function selectedPages(): string[] | null {
  const pageIds = [...document.querySelectorAll<HTMLInputElement>('input.page')].filter((b) => b.checked).map((b) => b.value);
  if (pageIds.length === 0) {
    $('status').textContent = 'Choisissez au moins une page.';
    return null;
  }
  return pageIds;
}

/** Prépare une nouvelle archive ; `suffix` distingue les exports partiels dans le nom du fichier. */
function openZip(nextMode: 'full' | 'svg', suffix: string): void {
  mode = nextMode;
  const stamp = new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-');
  archiveName = `${slug(fileName)}${suffix}__${stamp}.zip`;
  chunks = [];
  files = 0;
  bytes = 0;
  $('log').innerHTML = '';
  zip = new Zip((err, data, final) => {
    if (err) {
      log(`ZIP : ${err.message}`, true);
      return;
    }
    chunks.push(data);
    if (final) download();
  });
  busy(true);
}

$('startSvg').onclick = () => {
  const pageIds = selectedPages();
  if (!pageIds) return;
  const prefixes = $<HTMLTextAreaElement>('svgLayers').value.split('\n').map((s) => s.trim()).filter(Boolean);
  if (prefixes.length === 0) {
    $('status').textContent = 'Indiquez au moins un nom de calque.';
    return;
  }
  openZip('svg', '__svg');
  post({ type: 'svg-layers', prefixes, pageIds });
};

$('start').onclick = () => {
  const pageIds = selectedPages();
  if (!pageIds) return;
  openZip('full', '');
  post({
    type: 'start',
    options: {
      pageIds,
      pngScale: Number($<HTMLSelectElement>('scale').value),
      includeRest: $<HTMLInputElement>('rest').checked,
      includeScreens: $<HTMLInputElement>('screens').checked,
      includeComponentPngs: $<HTMLInputElement>('variants').checked,
      includeSvg: $<HTMLInputElement>('svg').checked,
      includeImages: $<HTMLInputElement>('images').checked,
    },
  });
};

$('cancel').onclick = () => post({ type: 'cancel' });
$('close').onclick = () => post({ type: 'close' });

post({ type: 'init' });
