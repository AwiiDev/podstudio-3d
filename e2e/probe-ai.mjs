import { chromium } from '@playwright/test';
const [user, pass] = process.argv.slice(2);
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
page.on('response', async (r) => {
  if (r.url().includes('/podstudio/v1/ai')) console.log('GET /ai', r.status(), (await r.text()).slice(0, 200));
});
await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
const t0 = Date.now();
await page.locator('.ps-rail__btn').nth(3).click();
await page.locator('.ps-drawer textarea, .ps-drawer .ps-hint').first().waitFor({ timeout: 30000 });
console.log('AI panel ready after', Date.now() - t0, 'ms');
await page.screenshot({ path: 'shots/ai-panel.png' });

await page.goto('http://localhost/podstudio/wp-login.php');
await page.fill('#user_login', user);
await page.fill('#user_pass', pass);
await page.click('#wp-submit');
await page.waitForLoadState('networkidle');
await page.goto('http://localhost/podstudio/wp-admin/post.php?post=11&action=edit');
await page.locator('a[href="#podstudio_product_data"]').first().click();
await page.waitForTimeout(800);
await page.locator('.podstudio-zone').first().screenshot({ path: 'shots/admin-zone-card.png' });
await browser.close();
