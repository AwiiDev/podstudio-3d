// Exploratory run: opens the studio, performs the main actions, screenshots each step, logs console errors.
import { chromium } from '@playwright/test';
import { mkdirSync, writeFileSync } from 'node:fs';
import zlib from 'node:zlib';

const base = process.argv[2] ?? 'http://localhost/podstudio';
const out = new URL('./shots/', import.meta.url).pathname.replace(/^\/([A-Z]:)/, '$1');
mkdirSync(out, { recursive: true });

// Minimal valid PNG generator (solid colour with a circle) for the upload test.
function png(w, h) {
  const raw = Buffer.alloc((w * 4 + 1) * h);
  for (let y = 0; y < h; y++) {
    raw[y * (w * 4 + 1)] = 0;
    for (let x = 0; x < w; x++) {
      const i = y * (w * 4 + 1) + 1 + x * 4;
      const inside = (x - w / 2) ** 2 + (y - h / 2) ** 2 < (w / 2.4) ** 2;
      raw[i] = inside ? 255 : 0; raw[i + 1] = inside ? 140 : 0; raw[i + 2] = 0; raw[i + 3] = inside ? 255 : 0;
    }
  }
  const crc = (buf) => { let c, t = []; for (let n = 0; n < 256; n++) { c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; t[n] = c >>> 0; } let r = 0xffffffff; for (const b of buf) r = t[(r ^ b) & 0xff] ^ (r >>> 8); return (r ^ 0xffffffff) >>> 0; };
  const chunk = (type, data) => { const len = Buffer.alloc(4); len.writeUInt32BE(data.length); const td = Buffer.concat([Buffer.from(type), data]); const c = Buffer.alloc(4); c.writeUInt32BE(crc(td)); return Buffer.concat([len, td, c]); };
  const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 6;
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', ihdr), chunk('IDAT', zlib.deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]);
}
writeFileSync(out + 'logo.png', png(1600, 1600));

const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
for (const [label, viewport] of [['desktop', { width: 1440, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
  const page = await browser.newPage({ viewport, deviceScaleFactor: 1 });
  const errors = [];
  page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
  page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
  const shot = (n) => page.screenshot({ path: `${out}${label}-${n}.png` });

  await page.goto(`${base}/product/t-shirt-personnalisable/`);
  await page.locator('[data-podstudio-open]').click();
  await page.locator('.ps-topbar').waitFor({ timeout: 20000 });
  await page.waitForTimeout(2500);
  await shot('1-open');

  await page.getByRole('button', { name: /Ajouter un titre/ }).click();
  await page.waitForTimeout(500);
  await shot('2-text');

  await page.locator('.ps-rail__btn').nth(1).click();
  await page.locator('input[type=file]').first().setInputFiles(out + 'logo.png');
  await page.waitForTimeout(2500);
  await shot('3-image');

  await page.locator('.ps-rail__btn').nth(2).click();
  await page.locator('.ps-shape-tile').nth(4).click();
  await page.waitForTimeout(400);
  await shot('4-shape');

  await page.locator('.ps-rail__btn').nth(3).click();
  await page.waitForTimeout(300);
  await shot('5-layers');

  await page.getByRole('tab', { name: 'Aperçu 3D' }).click();
  await page.waitForTimeout(3000);
  await shot('6-3d');

  await page.getByRole('tab', { name: 'Design' }).click();
  await page.waitForTimeout(2000);
  const save = await page.locator('.ps-save').innerText();
  console.log(`[${label}] save indicator: ${save.trim() || '(icon only)'}; errors: ${errors.length}`);
  for (const e of errors) console.log('   ', e.slice(0, 300));
  await page.close();
}
await browser.close();
