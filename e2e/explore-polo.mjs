import { chromium } from '@playwright/test';
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
const errors = [];
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
const rail = (label) => page.locator('.ps-rail__btn', { hasText: label });
const zoneTab = (i) => page.locator('.ps-zone-tab').nth(i);

await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.waitForTimeout(2000);
const names = await page.locator('.ps-zone-tab span').allInnerTexts();
console.log('views:', names.join(' | '));

// Front: template with a palette.
await rail('Modèles').click();
await page.locator('.ps-tpl img').first().waitFor({ timeout: 20000 });
await page.locator('.ps-palette').nth(6).click();
await page.waitForTimeout(800);
await page.locator('.ps-tpl').nth(2).click();
await page.waitForTimeout(1200);
await page.screenshot({ path: 'shots/polo-front.png' });

// Back: a text style.
await zoneTab(names.indexOf('Dos')).click();
await page.waitForTimeout(1500);
await rail('Texte').click();
await page.locator('.ps-style-tile').nth(0).click();
await page.waitForTimeout(1000);
await page.screenshot({ path: 'shots/polo-back.png' });

// Sleeves: an icon on each.
for (const label of ['Manche droite', 'Manche gauche']) {
  await zoneTab(names.indexOf(label)).click();
  await page.waitForTimeout(1500);
  if (!(await rail('Éléments').getAttribute('class')).includes('is-active')) await rail('Éléments').click();
  await page.locator('.ps-icon-tile').first().waitFor({ timeout: 20000 });
  await page.locator('.ps-icons input[type=search]').fill('crown');
  await page.waitForTimeout(400);
  await page.locator('.ps-icon-tile').first().click();
  await page.waitForTimeout(800);
}
await page.screenshot({ path: 'shots/polo-sleeve.png' });

await page.locator('.ps-segmented button').nth(1).click();
await zoneTab(names.indexOf('Devant')).click();
await page.waitForTimeout(5000);
await page.screenshot({ path: 'shots/polo-realistic.png' });
console.log('errors:', errors.length, errors.join(' | ').slice(0, 300));
await browser.close();
