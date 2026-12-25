// Test fixture only: renders 24 frames of the plain product from the reconstruction, to exercise the
// 360° sequence pipeline end to end (real merchant photos replace these).
import { chromium } from '@playwright/test';
import fs from 'node:fs';
const out = process.argv[2];
const browser = await chromium.launch({ args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.locator('.ps-segmented button').nth(1).click();
const c = page.locator('.ps-turntable canvas.ps-spin');
await c.waitFor({ timeout: 30000 });
await page.waitForTimeout(800);
await page.locator('.ps-spin__tools .ps-chip').first().click();
await page.locator('.ps-mockups__thumb').first().click();
await page.waitForTimeout(1800);
const box = await c.boundingBox();
const y = box.y + box.height * 0.8;
for (let i = 0; i < 24; i++) {
  if (i) {
    await page.mouse.move(box.x + box.width / 2, y);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width / 2 - 24.93, y, { steps: 6 });
    await page.waitForTimeout(150);
    await page.mouse.up();
    await page.waitForTimeout(250);
  }
  const data = await c.evaluate((el) => el.toDataURL('image/png'));
  fs.writeFileSync(`${out}/frame-${String(i + 1).padStart(2, '0')}.png`, Buffer.from(data.split(',')[1], 'base64'));
}
await browser.close();
