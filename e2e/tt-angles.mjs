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
if (process.argv[2] === 'design') {
  await rail('Modèles').click();
  await page.locator('.ps-tpl img').first().waitFor({ timeout: 20000 });
  await page.locator('.ps-tpl').nth(2).click();
  await page.waitForTimeout(500);
  await page.locator('.ps-zone-tab', { hasText: 'Côté gauche' }).click();
  await page.waitForTimeout(800);
  await rail('Texte').click();
  await page.locator('.ps-preset--h1').click();
  await page.waitForTimeout(500);
  await page.locator('.ps-textarea').fill('WRAP AROUND');
  const num = page.locator('.ps-num input');
  await num.nth(2).fill('420');
  await num.nth(0).fill('230');
  await page.waitForTimeout(400);
  await page.keyboard.press('Escape');
  await page.locator('.ps-zone-tab', { hasText: 'Dos' }).click();
  await page.waitForTimeout(1500);
  await page.locator('.ps-stage').screenshot({ path: 'shots/tta-back-2d.png' });
  await page.locator('.ps-zone-tab', { hasText: 'Devant' }).click();
  await page.waitForTimeout(400);
}
await page.locator('.ps-segmented button').nth(1).click();
await page.locator('.ps-turntable canvas.ps-spin').waitFor({ timeout: 30000 });
await page.waitForTimeout(800);
await page.locator('.ps-spin__tools .ps-chip').click(); // stop auto
await page.locator('.ps-mockups__thumb').first().click(); // front
await page.waitForTimeout(1800);
const c = page.locator('.ps-turntable canvas.ps-spin');
const box = await c.boundingBox();
const y = box.y + box.height * 0.8;
const tag = process.argv[2] || 'plain';
for (let i = 0; i <= 8; i++) {
  if (i) {
    // 37.4 px ≈ 22.5°; drag towards the left brings the wearer's left side round.
    await page.mouse.move(box.x + box.width / 2, y);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width / 2 - 37.4, y, { steps: 8 });
    await page.waitForTimeout(150);
    await page.mouse.up();
  }
  await page.waitForTimeout(350);
  await c.screenshot({ path: `shots/tta-${tag}-${String(i * 22.5).replace('.', '_')}.png` });
}
console.log('errors:', errors.length, errors.join(' | ').slice(0, 600));
await browser.close();
