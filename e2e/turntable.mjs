import { chromium } from '@playwright/test';
const browser = await chromium.launch({ args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
const errors = [];
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
const rail = (label) => page.locator('.ps-rail__btn', { hasText: label });

await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.waitForTimeout(1200);
// Front: a template.
await rail('Modèles').click();
await page.locator('.ps-tpl img').first().waitFor({ timeout: 20000 });
await page.locator('.ps-tpl').nth(2).click();
await page.waitForTimeout(500);
// Left side: a wide text running past the side towards the back.
await page.locator('.ps-zone-tab', { hasText: 'Côté gauche' }).click();
await page.waitForTimeout(800);
await rail('Texte').click();
await page.locator('.ps-panel-body button').first().click();
await page.waitForTimeout(500);
const ta = page.locator('.ps-textarea');
await ta.fill('WRAP AROUND');
const num = page.locator('.ps-num input');
await num.nth(2).fill('520'); // width mm
await num.nth(0).fill('260'); // x: right of the side photo = towards the back
await page.waitForTimeout(600);
await page.keyboard.press('Escape');
await page.locator('.ps-stage').screenshot({ path: 'shots/tt-side-2d.png' });
// Back view in 2D: the wrapped part must show.
await page.locator('.ps-zone-tab', { hasText: 'Dos' }).click();
await page.waitForTimeout(1500);
await page.locator('.ps-stage').screenshot({ path: 'shots/tt-back-2d.png' });

await page.locator('.ps-segmented button').nth(1).click();
await page.locator('.ps-turntable canvas.ps-spin').waitFor({ timeout: 30000 });
await page.waitForTimeout(2500);
await page.locator('.ps-chip', { hasText: '360' }).click(); // stop auto
const c = page.locator('.ps-turntable canvas.ps-spin');
const box = await c.boundingBox();
const y = box.y + box.height / 2;
for (const [i, dx] of [[0, 0], [1, -75], [2, -75], [3, -75], [4, -75], [5, -75]].entries()) {
  if (dx[1]) {
    await page.mouse.move(box.x + box.width / 2, y);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width / 2 + dx[1], y, { steps: 12 });
    await page.waitForTimeout(200);
    await page.mouse.up();
  }
  await page.waitForTimeout(500);
  await c.screenshot({ path: `shots/tt-angle-${i}.png` });
}
console.log('errors:', errors.length, errors.join(' | ').slice(0, 600));
await browser.close();
