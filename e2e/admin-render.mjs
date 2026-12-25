// Product page → PODStudio tab → "3D / 360° rotation" block: sources, panels, AI provider and key field.
import { chromium } from '@playwright/test';
const [user, pass] = process.argv.slice(2);
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = [];
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
page.on('console', (m) => m.type() === 'error' && errors.push('console: ' + m.text()));
await page.goto('http://localhost/podstudio/wp-login.php');
await page.fill('#user_login', user);
await page.fill('#user_pass', pass);
await page.click('#wp-submit');
await page.waitForLoadState('networkidle');
await page.goto('http://localhost/podstudio/wp-admin/post.php?post=11&action=edit');
await page.locator('a[href="#podstudio_product_data"]').first().click();
await page.waitForTimeout(600);
const block = page.locator('.podstudio-render');
const visible = async () =>
  (await block.locator('[data-for]').evaluateAll((els) => els.filter((e) => !e.hidden).map((e) => e.dataset.for))).join(',');

console.log('auto →', await visible());
await block.screenshot({ path: 'shots/admin-render-auto.png' });
for (const source of ['photos', 'spin', 'model']) {
  await block.locator(`input[value="${source}"]`).check();
  console.log(source, '→', await visible());
}
await block.screenshot({ path: 'shots/admin-render-model.png' });

// Key field shown for a provider without key; generating without a key asks for it.
console.log('key field visible:', await block.locator('.podstudio-ai3d__key').isVisible());
await block.locator('.podstudio-ai-model').click();
console.log('status:', await block.locator('.podstudio-ai-status').innerText());
await block.locator('input[name="podstudio_ai3d_provider"][value="stability"]').check();
console.log('signup link:', await block.locator('.podstudio-ai3d__signup').getAttribute('href'));
await block.locator('#podstudio_ai3d_key').fill('short');
await block.locator('.podstudio-ai3d-save').click();
await page.waitForTimeout(1500);
console.log('bad key:', await block.locator('.podstudio-ai-status').innerText());

await page.setViewportSize({ width: 820, height: 1000 });
await page.waitForTimeout(300);
await block.screenshot({ path: 'shots/admin-render-narrow.png' });
console.log('errors:', errors.length, errors.join(' | ').slice(0, 400));
await browser.close();
