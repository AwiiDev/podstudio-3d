import { chromium } from '@playwright/test';
const [user, pass] = process.argv.slice(2);
const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = [];
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));

// Customer studio in French.
await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.waitForTimeout(1500);
await page.locator('.ps-style-tile').nth(1).click();
await page.waitForTimeout(300);
await page.locator('.ps-rail__btn').nth(3).click(); // AI panel
await page.waitForTimeout(1200);
await page.screenshot({ path: 'shots/fr-studio-ai.png' });

// Merchant product screen.
await page.goto('http://localhost/podstudio/wp-login.php');
await page.fill('#user_login', user);
await page.fill('#user_pass', pass);
await page.click('#wp-submit');
await page.waitForLoadState('networkidle');
await page.goto('http://localhost/podstudio/wp-admin/post.php?post=11&action=edit');
await page.locator('.podstudio_options a, li.podstudio_tab a, a[href="#podstudio_product_data"]').first().click();
await page.waitForTimeout(800);
await page.locator('#podstudio_product_data').screenshot({ path: 'shots/admin-product.png' });
await page.goto('http://localhost/podstudio/wp-admin/admin.php?page=podstudio-settings&tab=ai');
await page.screenshot({ path: 'shots/admin-ai.png', fullPage: true });
console.log('errors:', errors.length, errors.join(' | ').slice(0, 400));
await browser.close();
