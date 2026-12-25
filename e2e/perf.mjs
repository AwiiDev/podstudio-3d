import { chromium } from '@playwright/test';
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
await page.addInitScript(() => {
  window.__long = [];
  new PerformanceObserver((l) => l.getEntries().forEach((e) => window.__long.push(Math.round(e.duration)))).observe({ type: 'longtask', buffered: true });
});
await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.waitForLoadState('networkidle');
const t0 = Date.now();
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
const tUi = Date.now() - t0;
await page.locator('.ps-stage canvas').first().waitFor();
await page.waitForTimeout(2500);
const long1 = await page.evaluate(() => window.__long.splice(0));
const t1 = Date.now();
await page.locator('.ps-segmented button').nth(1).click();
await page.locator('.ps-turntable canvas.ps-spin').waitFor({ timeout: 30000 });
await page.waitForFunction(() => !document.querySelector('.ps-turntable__loading') , null, { timeout: 30000 }).catch(() => {});
const tSpin = Date.now() - t1;
// Frame rate while auto-rotating.
const fps = await page.evaluate(() => new Promise((res) => { let n = 0; const s = performance.now(); const f = () => { n++; if (performance.now() - s < 2000) requestAnimationFrame(f); else res(Math.round(n / 2)); }; requestAnimationFrame(f); }));
const long2 = await page.evaluate(() => window.__long.splice(0));
console.log(JSON.stringify({ openUiMs: tUi, longTasksOpen: long1, spinReadyMs: tSpin, fps, longTasksSpin: long2 }));
await browser.close();
