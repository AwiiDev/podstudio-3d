import { chromium } from '@playwright/test';
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
page.on('response', async (r) => {
  if (r.url().includes('/podstudio/v1/uploads')) console.log('upload response', r.status(), (await r.text()).slice(0, 300));
});
await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.locator('.ps-rail__btn').nth(1).click();
const t0 = Date.now();
await page.locator('input[type=file]').first().setInputFiles(new URL('./shots/logo.png', import.meta.url).pathname.replace(/^\/([A-Z]:)/, '$1'));
await page.waitForFunction(() => !document.querySelector('.podstudio-host').shadowRoot.querySelector('.ps-dropzone button[disabled]'), null, { timeout: 60000 });
console.log('upload finished after', Date.now() - t0, 'ms');
const toast = await page.locator('.ps-toast').allInnerTexts();
console.log('toast:', toast);
await page.waitForTimeout(800);
await page.screenshot({ path: 'shots/probe-upload.png' });
await browser.close();
