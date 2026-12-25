import { chromium } from '@playwright/test';
const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
const errors = [];
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
const rail = (label) => page.locator('.ps-rail__btn', { hasText: label });

// ---- T-shirt: templates, icons, QR.
await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await rail('Modèles').click();
await page.locator('.ps-tpl img').first().waitFor({ timeout: 20000 });
await page.waitForTimeout(1500);
await page.screenshot({ path: 'shots/premium-templates.png' });
await page.locator('.ps-palette').nth(6).click();
await page.waitForTimeout(1200);
await page.locator('.ps-tpl').nth(2).click();
await page.waitForTimeout(800);
await page.screenshot({ path: 'shots/premium-template-applied.png' });

await rail('Éléments').click();
await page.locator('.ps-icon-tile').first().waitFor({ timeout: 20000 });
await page.locator('.ps-icons input[type=search]').fill('rocket');
await page.waitForTimeout(400);
const found = await page.locator('.ps-icon-tile').count();
await page.locator('.ps-icon-tile').first().click();
await page.waitForTimeout(600);
await page.screenshot({ path: 'shots/premium-icons.png' });
console.log('icon search "rocket":', found, 'results');

// ---- Mug: exact 3D model, drag an element directly on it.
await page.goto('http://localhost/podstudio/product/mug-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.waitForTimeout(1200);
await page.locator('.ps-preset--h1').click();
await page.waitForTimeout(500);
await page.locator('.ps-segmented button').nth(1).click(); // 3D
await page.waitForTimeout(3500);
await page.mouse.click(5, 450); // deselect via empty area of the page chrome
const xBefore = await page.locator('.ps-props .ps-num input').first().inputValue().catch(() => '');
const canvas = await page.locator('.ps-viewer__canvas canvas').boundingBox();
const cx = canvas.x + canvas.width / 2;
const cy = canvas.y + canvas.height / 2;
await page.mouse.move(cx, cy);
await page.mouse.down();
for (let i = 1; i <= 10; i++) await page.mouse.move(cx + i * 8, cy + i * 3);
await page.mouse.up();
await page.waitForTimeout(800);
const xAfter = await page.locator('.ps-props .ps-num input').first().inputValue().catch(() => '');
console.log('3D drag: X before', xBefore || '(no selection)', '→ after', xAfter);
await page.screenshot({ path: 'shots/premium-mug-3d.png' });

console.log('errors:', errors.length);
for (const e of errors) console.log('  ', e.slice(0, 300));
await browser.close();
