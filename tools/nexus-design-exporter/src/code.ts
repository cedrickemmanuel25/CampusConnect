/**
 * NEXUS Design Exporter — bac à sable Figma (lecture seule).
 *
 * Le plugin n'appelle AUCUN setter ni aucune fonction de création/modification : uniquement des
 * lectures (propriétés, findAll, get*Async) et des exports (exportAsync, getBytesAsync).
 * Les fichiers produits sont envoyés un par un à l'interface, qui les assemble en ZIP.
 */

type Options = {
  pageIds: string[];
  pngScale: number;
  includeRest: boolean;
  includeScreens: boolean;
  includeComponentPngs: boolean;
  includeSvg: boolean;
  includeImages: boolean;
};

const VERSION = '1.0.0';
let cancelled = false;
const warnings: string[] = [];

/* ------------------------------------------------------------------ utilitaires */

function slug(value: string, max = 60): string {
  const s = value.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9]+/g, '-').replace(/^-+|-+$/g, '').toLowerCase();
  return (s || 'sans-nom').slice(0, max);
}

function fid(id: string): string {
  return id.replace(/[:;]/g, '-');
}

/** JSON sûr : figma.mixed → "MIXED", Uint8Array exclus. */
function json(value: unknown): string {
  return JSON.stringify(value, (_k, v) => {
    if (typeof v === 'symbol') return 'MIXED';
    if (v instanceof Uint8Array) return `[${v.length} octets]`;
    return v;
  }, 2);
}

function send(path: string, data: Uint8Array | string, compress = true): void {
  figma.ui.postMessage({ type: 'file', path, data, compress });
}

function progress(label: string, done: number, total: number): void {
  figma.ui.postMessage({ type: 'progress', label, done, total });
}

function check(): void {
  if (cancelled) throw new Error('CANCELLED');
}

function warn(text: string): void {
  warnings.push(text);
  figma.ui.postMessage({ type: 'log', level: 'warn', text });
}

function imageExt(bytes: Uint8Array): string {
  if (bytes[0] === 0x89 && bytes[1] === 0x50) return 'png';
  if (bytes[0] === 0xff && bytes[1] === 0xd8) return 'jpg';
  if (bytes[0] === 0x47 && bytes[1] === 0x49) return 'gif';
  if (bytes[0] === 0x52 && bytes[1] === 0x49 && bytes[8] === 0x57) return 'webp';
  return 'bin';
}

/** Empreinte FNV-1a (déduplication des SVG identiques). */
function fnv(bytes: Uint8Array): string {
  let h = 0x811c9dc5;
  for (let i = 0; i < bytes.length; i++) {
    h ^= bytes[i];
    h = Math.imul(h, 0x01000193) >>> 0;
  }
  return h.toString(16);
}

function box(node: SceneNode): Rect | null {
  return 'absoluteBoundingBox' in node ? node.absoluteBoundingBox : null;
}

/** Chemin lisible : Page / Section / … / Nœud. */
function namePath(node: BaseNode): string {
  const parts: string[] = [];
  let n: BaseNode | null = node;
  while (n && n.type !== 'DOCUMENT') {
    parts.unshift(n.name);
    n = n.parent;
  }
  return parts.join(' / ');
}

/** Écran = nœud dont le parent est la page ou une section. */
function isScreen(node: SceneNode): boolean {
  const p = node.parent;
  return !!p && (p.type === 'PAGE' || p.type === 'SECTION') && node.type !== 'SECTION';
}

function screenOf(node: BaseNode): SceneNode | null {
  let n: BaseNode | null = node;
  while (n && n.type !== 'PAGE' && n.type !== 'DOCUMENT') {
    if (n.type !== 'SECTION' && isScreen(n as SceneNode)) return n as SceneNode;
    n = n.parent;
  }
  return null;
}

/** Dossier de section(s) au-dessus d'un écran. */
function sectionDir(node: SceneNode): string {
  const parts: string[] = [];
  let n: BaseNode | null = node.parent;
  while (n && n.type === 'SECTION') {
    parts.unshift(slug(n.name, 40));
    n = n.parent;
  }
  return parts.length ? parts.join('/') + '/' : '';
}

function paintsOf(node: SceneNode): Paint[] {
  const out: Paint[] = [];
  for (const key of ['fills', 'strokes'] as const) {
    if (key in node) {
      const v = (node as unknown as Record<string, unknown>)[key];
      if (Array.isArray(v)) out.push(...(v as Paint[]));
    }
  }
  return out;
}

/* ------------------------------------------------------------------ données globales */

async function exportVariables(): Promise<void> {
  const collections = await figma.variables.getLocalVariableCollectionsAsync();
  const variables = await figma.variables.getLocalVariablesAsync();
  const names = new Map(variables.map((v) => [v.id, v.name]));
  send('tokens/variables.json', json({
    collections: collections.map((c) => ({
      id: c.id, key: c.key, name: c.name, modes: c.modes, defaultModeId: c.defaultModeId,
      hiddenFromPublishing: c.hiddenFromPublishing, variableIds: c.variableIds,
    })),
    variables: variables.map((v) => ({
      id: v.id, key: v.key, name: v.name, description: v.description, collectionId: v.variableCollectionId,
      resolvedType: v.resolvedType, scopes: v.scopes, codeSyntax: v.codeSyntax, hiddenFromPublishing: v.hiddenFromPublishing,
      valuesByMode: v.valuesByMode,
      aliases: Object.fromEntries(Object.entries(v.valuesByMode).map(([mode, val]) => [mode,
        typeof val === 'object' && val !== null && (val as VariableAlias).type === 'VARIABLE_ALIAS' ? names.get((val as VariableAlias).id) ?? null : null])),
    })),
  }));
}

async function exportStyles(): Promise<void> {
  const [paint, text, effect, grid] = await Promise.all([
    figma.getLocalPaintStylesAsync(), figma.getLocalTextStylesAsync(), figma.getLocalEffectStylesAsync(), figma.getLocalGridStylesAsync(),
  ]);
  const base = (s: BaseStyle) => ({ id: s.id, key: s.key, name: s.name, description: s.description, remote: s.remote });
  let animation: unknown[] = [];
  try {
    const api = figma as unknown as { getLocalCustomAnimationStylesAsync?: () => Promise<BaseStyle[]> };
    if (typeof api.getLocalCustomAnimationStylesAsync === 'function') {
      animation = (await api.getLocalCustomAnimationStylesAsync()).map((s) => ({ ...base(s), raw: JSON.parse(json(s)) }));
    }
  } catch (e) {
    warn(`Styles d'animation illisibles : ${String(e)}`);
  }
  send('tokens/styles.json', json({
    paint: paint.map((s) => ({ ...base(s), paints: s.paints, boundVariables: s.boundVariables })),
    text: text.map((s) => ({
      ...base(s), fontName: s.fontName, fontSize: s.fontSize, lineHeight: s.lineHeight, letterSpacing: s.letterSpacing,
      paragraphSpacing: s.paragraphSpacing, paragraphIndent: s.paragraphIndent, textCase: s.textCase,
      textDecoration: s.textDecoration, leadingTrim: s.leadingTrim, listSpacing: s.listSpacing, boundVariables: s.boundVariables,
    })),
    effect: effect.map((s) => ({ ...base(s), effects: s.effects, boundVariables: s.boundVariables })),
    grid: grid.map((s) => ({ ...base(s), layoutGrids: s.layoutGrids, boundVariables: s.boundVariables })),
    animation,
  }));
}

/* ------------------------------------------------------------------ page */

type Ctx = {
  nodeIndex: unknown[];
  reactions: unknown[];
  frames: unknown[];
  motion: unknown[];
  componentSets: unknown[];
  components: unknown[];
  instances: unknown[];
  imageUses: Map<string, { nodeId: string; nodeName: string; scaleMode: string; page: string }[]>;
  svgCandidates: SceneNode[];
  screens: SceneNode[];
  variants: SceneNode[];
  names: Map<string, { name: string; type: string; screenId: string | null; page: string }>;
};

const VECTOR_TYPES = new Set(['VECTOR', 'BOOLEAN_OPERATION', 'STAR', 'LINE', 'ELLIPSE', 'POLYGON', 'RECTANGLE']);
const DRAWN_TYPES = new Set(['VECTOR', 'BOOLEAN_OPERATION', 'STAR', 'POLYGON', 'LINE']);
const CONTAINER_TYPES = new Set(['GROUP', 'FRAME', 'COMPONENT', 'INSTANCE', 'BOOLEAN_OPERATION']);

/** Sous-arbre purement vectoriel (icône / illustration) : renvoie [vectoriel, contient un tracé]. */
function vectorInfo(node: SceneNode, memo: Map<string, [boolean, boolean]>): [boolean, boolean] {
  const cached = memo.get(node.id);
  if (cached) return cached;
  let result: [boolean, boolean];
  if (paintsOf(node).some((p) => p.type === 'IMAGE' || p.type === 'VIDEO')) {
    result = [false, false];
  } else if (CONTAINER_TYPES.has(node.type) && 'children' in node) {
    let ok = node.children.length > 0;
    let drawn = DRAWN_TYPES.has(node.type);
    for (const child of node.children) {
      if (!child.visible) continue;
      const [v, d] = vectorInfo(child, memo);
      ok = ok && v;
      drawn = drawn || d;
    }
    result = [ok, drawn];
  } else if (VECTOR_TYPES.has(node.type)) {
    result = [true, DRAWN_TYPES.has(node.type)];
  } else {
    result = [false, false];
  }
  memo.set(node.id, result);
  return result;
}

function collectSvg(node: SceneNode, memo: Map<string, [boolean, boolean]>, out: SceneNode[]): void {
  if (!node.visible) return;
  const [vector, drawn] = vectorInfo(node, memo);
  if (vector && drawn) {
    out.push(node);
    return;
  }
  if ('children' in node) for (const child of node.children) collectSvg(child, memo, out);
}

async function scanPage(page: PageNode, ctx: Ctx): Promise<void> {
  const pageName = page.name;
  const all = page.findAll(() => true);
  let i = 0;
  for (const node of all) {
    if (++i % 500 === 0) {
      progress(`Analyse « ${pageName} »`, i, all.length);
      check();
      await new Promise((r) => setTimeout(r, 0));
    }
    const screen = screenOf(node);
    ctx.names.set(node.id, { name: node.name, type: node.type, screenId: screen ? screen.id : null, page: pageName });
    ctx.nodeIndex.push({
      id: node.id, name: node.name, type: node.type, page: pageName, parentId: node.parent ? node.parent.id : null,
      screenId: screen ? screen.id : null, path: namePath(node), visible: node.visible,
      x: 'x' in node ? node.x : null, y: 'y' in node ? node.y : null,
      width: 'width' in node ? node.width : null, height: 'height' in node ? node.height : null,
      rotation: 'rotation' in node ? node.rotation : null, absoluteBoundingBox: box(node),
    });

    if (isScreen(node)) ctx.screens.push(node);

    if ('reactions' in node && node.reactions.length > 0) {
      ctx.reactions.push({ nodeId: node.id, nodeName: node.name, nodeType: node.type, screenId: screen ? screen.id : null, page: pageName, reactions: node.reactions });
    }

    if (node.type === 'FRAME' || node.type === 'COMPONENT' || node.type === 'INSTANCE') {
      const f = node as FrameNode;
      if (isScreen(node) || f.overflowDirection !== 'NONE' || f.numberOfFixedChildren > 0) {
        ctx.frames.push({
          id: f.id, name: f.name, page: pageName, isScreen: isScreen(node), overflowDirection: f.overflowDirection,
          numberOfFixedChildren: f.numberOfFixedChildren, overlayPositionType: f.overlayPositionType,
          overlayBackground: f.overlayBackground, overlayBackgroundInteraction: f.overlayBackgroundInteraction,
          clipsContent: f.clipsContent, width: f.width, height: f.height,
        });
      }
    }

    try {
      const m = node as unknown as { animationStyles?: unknown[]; animations?: unknown; manualKeyframeTracks?: Record<string, unknown> };
      const hasStyles = Array.isArray(m.animationStyles) && m.animationStyles.length > 0;
      const hasTracks = m.manualKeyframeTracks && Object.keys(m.manualKeyframeTracks).length > 0;
      if (hasStyles || hasTracks) {
        ctx.motion.push({ nodeId: node.id, nodeName: node.name, page: pageName, animationStyles: m.animationStyles,
          animations: JSON.parse(json(m.animations ?? null)), manualKeyframeTracks: m.manualKeyframeTracks });
      }
    } catch {
      /* API Motion absente de cette version de Figma */
    }

    if (node.type === 'COMPONENT_SET') {
      ctx.componentSets.push({
        id: node.id, key: node.key, name: node.name, page: pageName, description: node.description,
        documentationLinks: node.documentationLinks, componentPropertyDefinitions: node.componentPropertyDefinitions,
        variants: node.children.map((c) => ({ id: c.id, name: c.name, variantProperties: (c as ComponentNode).variantProperties,
          width: (c as ComponentNode).width, height: (c as ComponentNode).height })),
      });
    } else if (node.type === 'COMPONENT') {
      const inSet = node.parent && node.parent.type === 'COMPONENT_SET';
      ctx.components.push({
        id: node.id, key: node.key, name: node.name, page: pageName, description: node.description,
        setId: inSet ? node.parent!.id : null, variantProperties: inSet ? node.variantProperties : null,
        componentPropertyDefinitions: inSet ? null : node.componentPropertyDefinitions, width: node.width, height: node.height,
      });
      if (inSet) ctx.variants.push(node);
    } else if (node.type === 'INSTANCE') {
      let main: ComponentNode | null = null;
      try { main = await node.getMainComponentAsync(); } catch { /* composant distant indisponible */ }
      ctx.instances.push({
        id: node.id, name: node.name, page: pageName, screenId: screen ? screen.id : null,
        mainComponentId: main ? main.id : null, mainComponentName: main ? main.name : null,
        mainComponentSet: main && main.parent && main.parent.type === 'COMPONENT_SET' ? main.parent.name : null,
        componentProperties: node.componentProperties, overrides: node.overrides,
      });
    }

    for (const p of paintsOf(node)) {
      if (p.type === 'IMAGE' && p.imageHash) {
        const list = ctx.imageUses.get(p.imageHash) ?? [];
        list.push({ nodeId: node.id, nodeName: node.name, scaleMode: p.scaleMode, page: pageName });
        ctx.imageUses.set(p.imageHash, list);
      }
    }
  }

  const memo = new Map<string, [boolean, boolean]>();
  for (const child of page.children) collectSvg(child, memo, ctx.svgCandidates);
}

/* ------------------------------------------------------------------ exports binaires */

async function exportPng(node: SceneNode, path: string, scale: number): Promise<void> {
  for (const s of [scale, 1, 0.5]) {
    if (s > scale) continue;
    try {
      const bytes = await node.exportAsync({ format: 'PNG', constraint: { type: 'SCALE', value: s } });
      send(path.replace('@SCALE', `@${s}x`), bytes, false);
      return;
    } catch (e) {
      if (s === 0.5) warn(`PNG impossible pour ${node.name} (${node.id}) : ${String(e)}`);
    }
  }
}

async function run(options: Options): Promise<void> {
  cancelled = false;
  warnings.length = 0;
  const started = new Date().toISOString();
  const pages = figma.root.children.filter((p) => options.pageIds.includes(p.id));

  progress('Variables et styles', 0, 1);
  await exportVariables();
  await exportStyles();

  const ctx: Ctx = {
    nodeIndex: [], reactions: [], frames: [], motion: [], componentSets: [], components: [], instances: [],
    imageUses: new Map(), svgCandidates: [], screens: [], variants: [], names: new Map(),
  };
  const pageInfo: unknown[] = [];

  for (const [pi, page] of pages.entries()) {
    check();
    progress(`Chargement « ${page.name} »`, pi, pages.length);
    await page.loadAsync();
    pageInfo.push({
      id: page.id, name: page.name, order: figma.root.children.indexOf(page), backgrounds: page.backgrounds,
      prototypeBackgrounds: page.prototypeBackgrounds, flowStartingPoints: page.flowStartingPoints,
      children: page.children.map((c) => ({ id: c.id, name: c.name, type: c.type })),
    });
    await scanPage(page, ctx);

    if (options.includeRest) {
      const dir = `pages/${String(figma.root.children.indexOf(page)).padStart(2, '0')}-${slug(page.name)}/rest`;
      for (const [ci, child] of page.children.entries()) {
        check();
        progress(`JSON_REST_V1 « ${page.name} »`, ci, page.children.length);
        try {
          const rest = await child.exportAsync({ format: 'JSON_REST_V1' });
          send(`${dir}/${slug(child.name)}__${fid(child.id)}.json`, JSON.stringify(rest));
        } catch (e) {
          warn(`JSON_REST_V1 impossible pour ${child.name} (${child.id}) : ${String(e)}`);
        }
      }
    }
  }

  // Prototype : réactions enrichies des noms de destination, flux, cadres (défilement, superpositions).
  const destinations = new Set<string>();
  const graph: unknown[] = [];
  for (const r of ctx.reactions as { nodeId: string; screenId: string | null; reactions: Reaction[] }[]) {
    for (const reaction of r.reactions) {
      const actions = reaction.actions ?? (reaction.action ? [reaction.action] : []);
      for (const a of actions) {
        if (a && a.type === 'NODE' && a.destinationId) {
          destinations.add(a.destinationId);
          const d = ctx.names.get(a.destinationId);
          graph.push({ from: r.nodeId, fromScreen: r.screenId, trigger: reaction.trigger, navigation: a.navigation,
            to: a.destinationId, toName: d ? d.name : null, toType: d ? d.type : null, toScreen: d ? d.screenId : null,
            transition: a.transition, overlayRelativePosition: a.overlayRelativePosition ?? null,
            resetScrollPosition: a.resetScrollPosition ?? null, resetInteractiveComponents: a.resetInteractiveComponents ?? null });
        }
      }
    }
  }
  const overlays = graph.filter((g) => (g as { navigation: string }).navigation === 'OVERLAY').map((g) => (g as { to: string }).to);
  send('prototype/reactions.json', json(ctx.reactions));
  send('prototype/graph.json', json(graph));
  send('prototype/frames.json', json(ctx.frames.map((f) => ({ ...(f as object), isDestination: destinations.has((f as { id: string }).id),
    isOverlayDestination: overlays.includes((f as { id: string }).id) }))));
  send('prototype/flows.json', json(pageInfo.map((p) => ({ page: (p as { name: string }).name, flowStartingPoints: (p as { flowStartingPoints: unknown }).flowStartingPoints }))));
  send('motion/node-animations.json', json(ctx.motion));
  send('components/component-sets.json', json(ctx.componentSets));
  send('components/components.json', json(ctx.components));
  send('components/instances.json', json(ctx.instances));
  send('index/pages.json', json(pageInfo));
  send('index/nodes.json', JSON.stringify(ctx.nodeIndex));
  send('assets/images-usage.json', json(Object.fromEntries(ctx.imageUses)));

  // Images sources (remplissages).
  const imageFiles: Record<string, string> = {};
  if (options.includeImages) {
    const hashes = [...ctx.imageUses.keys()];
    for (const [hi, hash] of hashes.entries()) {
      check();
      progress('Images', hi, hashes.length);
      try {
        const img = figma.getImageByHash(hash);
        if (!img) continue;
        const bytes = await img.getBytesAsync();
        const path = `assets/images/${hash}.${imageExt(bytes)}`;
        imageFiles[hash] = path;
        send(path, bytes, false);
      } catch (e) {
        warn(`Image ${hash} illisible : ${String(e)}`);
      }
    }
  }

  // Icônes et illustrations vectorielles (dédupliquées par composant principal puis par contenu).
  const svgIndex: unknown[] = [];
  if (options.includeSvg) {
    const seenMain = new Map<string, string>();
    const seenHash = new Map<string, string>();
    for (const [si, node] of ctx.svgCandidates.entries()) {
      check();
      if (si % 20 === 0) progress('SVG (icônes, illustrations)', si, ctx.svgCandidates.length);
      let mainId: string | null = null;
      if (node.type === 'INSTANCE') {
        try { const main = await node.getMainComponentAsync(); mainId = main ? main.id : null; } catch { /* distant */ }
        if (mainId && seenMain.has(mainId)) {
          svgIndex.push({ nodeId: node.id, name: node.name, screenId: ctx.names.get(node.id)?.screenId ?? null, file: seenMain.get(mainId), mainComponentId: mainId });
          continue;
        }
      }
      try {
        const bytes = await node.exportAsync({ format: 'SVG', svgIdAttribute: true, svgOutlineText: true });
        const h = fnv(bytes);
        let file = seenHash.get(h);
        if (!file) {
          file = `assets/svg/${slug(node.name)}__${fid(node.id)}.svg`;
          seenHash.set(h, file);
          send(file, bytes);
        }
        if (mainId) seenMain.set(mainId, file);
        const b = box(node);
        svgIndex.push({ nodeId: node.id, name: node.name, type: node.type, screenId: ctx.names.get(node.id)?.screenId ?? null,
          file, mainComponentId: mainId, width: b ? b.width : null, height: b ? b.height : null });
      } catch (e) {
        warn(`SVG impossible pour ${node.name} (${node.id}) : ${String(e)}`);
      }
    }
    send('assets/svg-index.json', json(svgIndex));
  }

  // Rendus PNG des écrans (référence visuelle uniquement) et des variantes de composants.
  const screenIndex: unknown[] = [];
  if (options.includeScreens) {
    for (const [i, node] of ctx.screens.entries()) {
      check();
      progress('Rendus des écrans', i, ctx.screens.length);
      const pageName = ctx.names.get(node.id)?.page ?? '';
      const page = pages.find((p) => p.name === pageName)!;
      const path = `pages/${String(figma.root.children.indexOf(page)).padStart(2, '0')}-${slug(pageName)}/screens/${sectionDir(node)}${slug(node.name, 80)}__${fid(node.id)}@SCALE.png`;
      await exportPng(node, path, options.pngScale);
      const b = box(node);
      screenIndex.push({ id: node.id, name: node.name, type: node.type, page: pageName, path: namePath(node),
        file: path.replace('@SCALE', `@${options.pngScale}x`), width: b ? b.width : null, height: b ? b.height : null });
    }
    send('index/screens.json', json(screenIndex));
  }
  if (options.includeComponentPngs) {
    for (const [i, node] of ctx.variants.entries()) {
      check();
      if (i % 10 === 0) progress('Rendus des variantes', i, ctx.variants.length);
      await exportPng(node, `components/png/${slug(node.parent!.name)}/${slug(node.name, 80)}__${fid(node.id)}@SCALE.png`, options.pngScale);
    }
  }

  send('manifest.json', json({
    tool: 'NEXUS Design Exporter', version: VERSION, file: figma.root.name, exportedAt: started, finishedAt: new Date().toISOString(),
    options, pages: pageInfo.map((p) => ({ id: (p as { id: string }).id, name: (p as { name: string }).name })),
    counts: {
      nodes: ctx.nodeIndex.length, screens: ctx.screens.length, reactions: ctx.reactions.length, prototypeLinks: graph.length,
      overlays: new Set(overlays).size, componentSets: ctx.componentSets.length, components: ctx.components.length,
      instances: ctx.instances.length, images: Object.keys(imageFiles).length, svgFiles: new Set((svgIndex as { file: string }[]).map((s) => s.file)).size,
      animatedNodes: ctx.motion.length,
    },
    warnings,
  }));
  figma.ui.postMessage({ type: 'done', warnings: warnings.length });
}

/* ------------------------------------------------------------------ calques nommés → SVG */

/** Visible si le nœud et tous ses ancêtres le sont. */
function reallyVisible(node: BaseNode): boolean {
  let n: BaseNode | null = node;
  while (n && n.type !== 'PAGE' && n.type !== 'DOCUMENT') {
    if ('visible' in n && !(n as SceneNode).visible) return false;
    n = n.parent;
  }
  return true;
}

/**
 * Exporte en SVG vectoriel (texte vectorisé, images intégrées) chaque calque visible dont le nom
 * commence par l'un des préfixes donnés — illustrations composées (aperçus d'application, etc.).
 * Un calque contenu dans un autre calque retenu n'est pas exporté séparément.
 */
async function runSvgLayers(prefixes: string[], pageIds: string[]): Promise<void> {
  cancelled = false;
  warnings.length = 0;
  const started = new Date().toISOString();
  const pages = figma.root.children.filter((p) => pageIds.includes(p.id));
  const index: unknown[] = [];
  for (const [pi, page] of pages.entries()) {
    check();
    progress(`Recherche des calques · ${page.name}`, pi, pages.length);
    await page.loadAsync();
    const matches = page.findAll((n) => prefixes.some((p) => n.name.startsWith(p))).filter(reallyVisible);
    const ids = new Set(matches.map((m) => m.id));
    const roots = matches.filter((m) => {
      let p = m.parent;
      while (p && p.type !== 'PAGE') {
        if (ids.has(p.id)) return false;
        p = p.parent;
      }
      return true;
    });
    for (const [i, node] of roots.entries()) {
      check();
      progress(`SVG · ${page.name}`, i, roots.length);
      const file = `illustrations/${slug(node.name)}__${fid(node.id)}.svg`;
      try {
        const bytes = await node.exportAsync({ format: 'SVG', svgOutlineText: true, svgIdAttribute: false });
        send(file, bytes);
        const b = box(node);
        const screen = screenOf(node);
        index.push({ id: node.id, name: node.name, page: page.name, path: namePath(node), screenId: screen ? screen.id : null,
          screenName: screen ? screen.name : null, width: b ? b.width : null, height: b ? b.height : null, file });
      } catch (e) {
        warn(`SVG impossible pour ${node.name} (${node.id}) : ${String(e)}`);
      }
    }
  }
  send('illustrations/index.json', json(index));
  send('manifest.json', json({ tool: 'NEXUS Design Exporter', version: VERSION, kind: 'svg-layers', file: figma.root.name,
    exportedAt: started, finishedAt: new Date().toISOString(), prefixes, counts: { illustrations: index.length }, warnings }));
  figma.ui.postMessage({ type: 'done', warnings: warnings.length });
}

/* ------------------------------------------------------------------ interface */

figma.showUI(__html__, { width: 440, height: 720, themeColors: true });

figma.ui.onmessage = async (msg: { type: string; options?: Options; prefixes?: string[]; pageIds?: string[] }) => {
  if (msg.type === 'init') {
    figma.ui.postMessage({ type: 'pages', fileName: figma.root.name, pages: figma.root.children.map((p) => ({ id: p.id, name: p.name })) });
  } else if (msg.type === 'cancel') {
    cancelled = true;
  } else if (msg.type === 'svg-layers' && msg.prefixes && msg.pageIds) {
    try {
      await runSvgLayers(msg.prefixes, msg.pageIds);
    } catch (e) {
      figma.ui.postMessage({ type: 'error', message: String(e instanceof Error ? e.message : e) });
    }
  } else if (msg.type === 'start' && msg.options) {
    try {
      cancelled = false;
      await run(msg.options);
    } catch (e) {
      figma.ui.postMessage({ type: 'error', message: String(e instanceof Error ? e.message : e) });
    }
  } else if (msg.type === 'close') {
    figma.closePlugin();
  }
};
