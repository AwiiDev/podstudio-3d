import { chromium } from '@playwright/test';
const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
const errors = [];
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.waitForTimeout(2000);
const tiles = page.locator('.ps-style-tile');
const n = await tiles.count();
for (let i = 0; i < n; i++) {
  await tiles.nth(i).click();
  await page.waitForTimeout(250);
  // Spread the styles over the shirt: nudge each new element with the keyboard.
  const dy = [-120, -60, 0, 60, 120, 180, -180, 240][i] ?? 0;
  for (let k = 0; k < Math.abs(dy) / 10; k++) await page.keyboard.press(dy < 0 ? 'Shift+ArrowUp' : 'Shift+ArrowDown');
}
await page.waitForTimeout(800);
await page.screenshot({ path: 'shots/styles-editor.png' });
await page.locator('.ps-segmented button').nth(1).click();
await page.waitForTimeout(4000);
await page.screenshot({ path: 'shots/styles-realistic.png' });
console.log('styles:', n, 'errors:', errors.length);
for (const e of errors) console.log('  ', e.slice(0, 300));
await browser.close();
