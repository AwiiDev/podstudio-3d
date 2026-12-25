// Converts the Tabler icon set (MIT) into compact path data for the studio:
//   src/generated/icons-index.json    [name, category, tags, hasOutline, hasFilled][]
//   src/generated/icons-outline.json  { name: "svg path d" }   (stroked, 24×24, stroke-width 2)
//   src/generated/icons-filled.json   { name: "svg path d" }   (filled, 24×24)
// Run: node scripts/build-icons.mjs
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
// The package's "exports" map hides package.json, so resolve the folder directly.
const pkg = join(here, '../node_modules/@tabler/icons');
const out = join(here, '../src/generated');
mkdirSync(out, { recursive: true });

const n = (v) => Number.parseFloat(v ?? '0');
const r3 = (v) => Math.round(v * 1000) / 1000;

function circle(a) {
  const cx = n(a.cx), cy = n(a.cy), r = n(a.r);
  return `M${r3(cx - r)} ${r3(cy)}a${r3(r)} ${r3(r)} 0 1 0 ${r3(2 * r)} 0a${r3(r)} ${r3(r)} 0 1 0 ${r3(-2 * r)} 0z`;
}

function rect(a) {
  const x = n(a.x), y = n(a.y), w = n(a.width), h = n(a.height);
  const rx = Math.min(n(a.rx ?? a.ry), w / 2, h / 2);
  if (!rx) return `M${x} ${y}h${w}v${h}h${-w}z`;
  return `M${r3(x + rx)} ${y}h${r3(w - 2 * rx)}a${rx} ${rx} 0 0 1 ${rx} ${rx}v${r3(h - 2 * rx)}a${rx} ${rx} 0 0 1 ${-rx} ${rx}h${r3(-(w - 2 * rx))}a${rx} ${rx} 0 0 1 ${-rx} ${-rx}v${r3(-(h - 2 * rx))}a${rx} ${rx} 0 0 1 ${rx} ${-rx}z`;
}

function toPath(nodes) {
  const parts = [];
  for (const [tag, attrs] of nodes) {
    if (tag === 'path') {
      // Tabler's invisible 24×24 bounding box.
      if (attrs.stroke === 'none' || attrs.d === 'M0 0h24v24H0z') continue;
      parts.push(attrs.d);
    } else if (tag === 'circle') parts.push(circle(attrs));
    else if (tag === 'rect') parts.push(rect(attrs));
  }
  return parts.join(' ');
}

const outline = JSON.parse(readFileSync(join(pkg, 'tabler-nodes-outline.json'), 'utf8'));
const filled = JSON.parse(readFileSync(join(pkg, 'tabler-nodes-filled.json'), 'utf8'));
const meta = JSON.parse(readFileSync(join(pkg, 'icons.json'), 'utf8'));

const outlineOut = {};
const filledOut = {};
for (const [name, nodes] of Object.entries(outline)) {
  const d = toPath(nodes);
  if (d) outlineOut[name] = d;
}
for (const [name, nodes] of Object.entries(filled)) {
  const d = toPath(nodes);
  if (d) filledOut[name] = d;
}
const index = Object.keys({ ...outlineOut, ...filledOut })
  .sort()
  .map((name) => [name, meta[name]?.category ?? '', (meta[name]?.tags ?? []).map(String).slice(0, 12), name in outlineOut ? 1 : 0, name in filledOut ? 1 : 0]);

writeFileSync(join(out, 'icons-outline.json'), JSON.stringify(outlineOut));
writeFileSync(join(out, 'icons-filled.json'), JSON.stringify(filledOut));
writeFileSync(join(out, 'icons-index.json'), JSON.stringify(index));
const categories = [...new Set(index.map((i) => i[1]).filter(Boolean))].sort();
console.log(`${index.length} icons (${Object.keys(outlineOut).length} outline, ${Object.keys(filledOut).length} filled), ${categories.length} categories`);
