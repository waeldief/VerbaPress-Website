/**
 * Builds the compatibility-strip logo lockups.
 *
 * Each entry in src/data/home.json compatibleWith.items names a mark in
 * public/compat/icons/. This script pairs that mark with the brand name and
 * writes one complete logo (mark + wordmark) per item, so the marquee can show
 * a single image instead of a bare icon plus separate HTML text.
 *
 * Run:  node tools/build-compat-logos.mjs
 *
 * Output: public/compat/<slug>.svg and public/compat/<slug>-dark.svg
 * (the mark is inlined as a data URI, because an SVG loaded through <img> is
 * not allowed to fetch external files).
 */
import { readFileSync, writeFileSync, existsSync } from 'node:fs';
import { join, dirname, basename } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const ICON_DIR = join(root, 'public/compat/icons');
const OUT_DIR = join(root, 'public/compat');

const data = JSON.parse(readFileSync(join(root, 'src/data/home.json'), 'utf8'));
const items = data.compatibleWith.items;

const FONT = "'Inter','DM Sans',system-ui,-apple-system,'Segoe UI',Arial,sans-serif";
const HEIGHT = 40;      // every lockup shares this height
const ICON = 32;
const GAP = 8;
const TEXT_X = ICON + GAP;
const FONT_SIZE = 16.5;
const CHAR_WIDTH = 9.1; // estimate for bold text at FONT_SIZE

const escapeXml = (s) =>
  s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

let built = 0;

for (const item of items) {
  const slug = basename(item.logo).replace(/\.(svg|png)$/i, '');
  const markPath = ['svg', 'png']
    .map((ext) => join(ICON_DIR, `${slug}.${ext}`))
    .find(existsSync);

  if (!markPath) {
    console.warn(`  ! ${item.name}: no mark found for ${slug}`);
    continue;
  }

  const ext = markPath.split('.').pop().toLowerCase();
  const mime = ext === 'svg' ? 'image/svg+xml' : 'image/png';
  const dataUri = `data:${mime};base64,${readFileSync(markPath).toString('base64')}`;

  // textLength pins the wordmark to one width whatever font the browser falls
  // back to, so the lockup box is identical everywhere.
  const textWidth = Math.round(item.name.length * CHAR_WIDTH);
  const width = TEXT_X + textWidth + 2;

  const render = (fill) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} ${HEIGHT}" width="${width}" height="${HEIGHT}" role="img" aria-label="${escapeXml(item.name)}">
  <image href="${dataUri}" x="0" y="${(HEIGHT - ICON) / 2}" width="${ICON}" height="${ICON}"/>
  <text x="${TEXT_X}" y="26" font-family="${FONT}" font-size="${FONT_SIZE}" font-weight="700" fill="${fill}" textLength="${textWidth}" lengthAdjust="spacingAndGlyphs">${escapeXml(item.name)}</text>
</svg>
`;

  writeFileSync(join(OUT_DIR, `${slug}.svg`), render('#4a5368'));
  writeFileSync(join(OUT_DIR, `${slug}-dark.svg`), render('#bcc6d6'));
  built += 1;
}

console.log(`built ${built} lockups (light + dark) in public/compat/`);
