import { chromium } from '@playwright/test';
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.locator('.ps-rail__btn.is-active').click(); // close the drawer for a wider stage
for (const label of ['Manche gauche', 'Manche droite']) {
  await page.locator('.ps-zone-tab', { hasText: label }).click();
  await page.waitForTimeout(2500);
  await page.locator('.ps-stage').screenshot({ path: `shots/sleeve-${label.includes('gauche') ? 'left' : 'right'}.png` });
}
await browser.close();
