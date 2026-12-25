import { chromium } from '@playwright/test';
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.locator('.ps-rail__btn', { hasText: 'Modèles' }).click();
await page.locator('.ps-palette').nth(2).waitFor();
const info = await page.locator('.ps-palette').nth(2).evaluate((el) => {
  const span = el.querySelector('span');
  const cs = getComputedStyle(el);
  const ss = span ? getComputedStyle(span) : null;
  return { button: { display: cs.display, w: el.clientWidth, h: el.clientHeight, padding: cs.padding }, span: span && { w: span.getBoundingClientRect().width, h: span.getBoundingClientRect().height, bg: ss.backgroundColor, display: ss.display, flex: ss.flex }, html: el.innerHTML.slice(0, 200) };
});
console.log(JSON.stringify(info, null, 1));
await browser.close();
