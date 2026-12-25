import { chromium } from '@playwright/test';
const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
const errors = [];
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
const rail = (label) => page.locator('.ps-rail__btn', { hasText: label });

await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.waitForTimeout(1500);
await rail('Modèles').click();
await page.locator('.ps-tpl img').first().waitFor({ timeout: 20000 });
await page.locator('.ps-palette').nth(6).click();
await page.waitForTimeout(500);
await page.locator('.ps-tpl').nth(2).click();
await page.waitForTimeout(800);
await page.locator('.ps-zone-tab', { hasText: 'Dos' }).click();
await page.waitForTimeout(1200);
await page.locator('.ps-tpl').nth(7).click();
await page.waitForTimeout(800);
await page.screenshot({ path: 'shots/360-editor-back.png' });

await page.locator('.ps-segmented button').nth(1).click();
const t0 = Date.now();
await page.waitForTimeout(6000);
for (const [label, file] of [['Devant', 'front'], ['Gauche', 'left'], ['Dos', 'back'], ['Droite', 'right']]) {
  await page.locator('.ps-viewer__views .ps-chip', { hasText: label }).click();
  await page.waitForTimeout(1500);
  await page.locator('.ps-stage').screenshot({ path: `shots/360-${file}.png` });
}
// Free rotation: drag on empty space to orbit to a 3/4 angle.
await page.locator('.ps-viewer__views .ps-chip', { hasText: 'Devant' }).click();
await page.waitForTimeout(1200);
const box = await page.locator('.ps-viewer__canvas canvas').boundingBox();
await page.mouse.move(box.x + 40, box.y + box.height / 2);
await page.mouse.down();
await page.mouse.move(box.x + 260, box.y + box.height / 2 - 20, { steps: 12 });
await page.mouse.up();
await page.waitForTimeout(1500);
await page.locator('.ps-stage').screenshot({ path: 'shots/360-three-quarter.png' });
console.log('3D ready+views in', Math.round((Date.now() - t0) / 1000), 's; errors:', errors.length, errors.join(' | ').slice(0, 300));
await browser.close();
