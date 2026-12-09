// Compile le plugin : dist/code.js (bac à sable Figma) et dist/ui.html (interface, script intégré).
import { build, context } from 'esbuild';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';

const watch = process.argv.includes('--watch');
mkdirSync('dist', { recursive: true });

const codeOptions = { entryPoints: ['src/code.ts'], bundle: true, outfile: 'dist/code.js', target: 'es2017', format: 'iife', logLevel: 'info' };

async function buildUi() {
  const result = await build({ entryPoints: ['src/ui.ts'], bundle: true, write: false, target: 'es2020', format: 'iife', minify: true });
  // Échapper « </script » et passer par une fonction : une chaîne de remplacement interpréterait les « $' », « $& »… du code minifié.
  const js = result.outputFiles[0].text.replace(/<\/script/gi, '<\\/script');
  const html = readFileSync('src/ui.html', 'utf8').replace('<!--UI_SCRIPT-->', () => `<script>${js}</script>`);
  if (html.includes('<!--UI_SCRIPT-->') || !html.includes(js)) throw new Error('Injection du script UI incorrecte');
  writeFileSync('dist/ui.html', html);
  console.log('  dist/ui.html');
}

if (watch) {
  const ctx = await context(codeOptions);
  await ctx.watch();
  await buildUi();
  console.log('Surveillance de src/code.ts (relancer pour l’interface).');
} else {
  await build(codeOptions);
  await buildUi();
}
