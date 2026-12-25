import { chromium } from '@playwright/test';
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
const errors = [];
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message));
const rail = (label) => page.locator('.ps-rail__btn', { hasText: label });
const stage = page.locator('.ps-stage');

await page.goto('http://localhost/podstudio/product/t-shirt-personnalisable/');
await page.locator('[data-podstudio-open]').click();
await page.locator('.ps-topbar').waitFor();
await page.waitForTimeout(1500);

// Line + arrow + star from the Elements panel.
await rail('Éléments').click();
await page.locator('.ps-tab', { hasText: 'Formes' }).click();
await page.locator('.ps-shape-tile', { hasText: 'Ligne' }).click();
await page.locator('.ps-shape-tile', { hasText: 'Flèche' }).click();
await page.locator('.ps-shape-tile', { hasText: 'Étoile' }).click();
await page.keyboard.press('Escape');
await stage.screenshot({ path: 'shots/canva-shapes.png' });
await page.waitForTimeout(400);
console.log('layers after shapes:', await page.locator('.ps-layer').count());

// Freehand drawing on the shirt.
await page.locator('.ps-tab', { hasText: 'Dessin' }).click();
await page.locator('.ps-draw .ps-swatch-btn').nth(3).click();
await page.locator('.ps-pen').nth(2).click();
await page.locator('.ps-draw').screenshot({ path: 'shots/canva-drawpanel.png' });
const b = await stage.boundingBox();
const cx = b.x + b.width / 2, cy = b.y + b.height * 0.55;
await page.mouse.move(cx - 120, cy);
await page.mouse.down();
for (let i = 0; i <= 40; i++) await page.mouse.move(cx - 120 + i * 6, cy + Math.sin(i / 4) * 40);
await page.mouse.up();
await page.waitForTimeout(400);
await page.keyboard.press('Escape');
await stage.screenshot({ path: 'shots/canva-draw.png' });

// Select all → group → distribute.
await page.keyboard.press('Control+a');
await page.waitForTimeout(300);
await page.keyboard.press('Control+g');
await page.waitForTimeout(300);
console.log('ungroup visible after Ctrl+G:', await page.locator('.ps-btn', { hasText: 'Dégrouper' }).count());
await page.keyboard.press('Control+Shift+g');
await page.waitForTimeout(300);
console.log('group visible after ungroup:', await page.locator('.ps-btn', { hasText: 'Grouper' }).count());
await page.locator('.ps-icon-btn[title="Répartir horizontalement"]').click();
await page.waitForTimeout(400);
await page.locator('.ps-props').screenshot({ path: 'shots/canva-props.png' });
await stage.screenshot({ path: 'shots/canva-distributed.png' });

await page.locator('.ps-layer', { hasText: 'Étoile' }).click().catch(() => {});
await page.waitForTimeout(300);
await page.locator('.ps-color .ps-icon-btn').first().click().catch((e) => console.log('no recent btn', e.message.slice(0, 80)));
await page.locator('.ps-props').screenshot({ path: 'shots/canva-recent.png' }).catch(() => {});
// Copy style from the star (front-most shape before the drawing) onto the line.
await page.locator('.ps-rail__btn', { hasText: 'Calques' }).click().catch(() => {});
console.log('layer names:', (await page.locator('.ps-layer').allInnerTexts()).map((s) => s.trim()).join(' | '));
console.log('errors:', errors.length, errors.join(' | ').slice(0, 400));
await browser.close();
