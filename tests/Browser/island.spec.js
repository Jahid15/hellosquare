// The short message ("island"): a dot while saving, the message, then gone. Admin and shop.
import { test, expect } from '@playwright/test';
import { ADMIN, STAFF_PASSWORD } from './env.js';

const island = (page) => page.locator('.hs-island');
const fits = async (page) => {
    await page.waitForTimeout(700); // let it finish growing
    const b = await island(page).boundingBox();
    expect(b.x).toBeGreaterThanOrEqual(0);
    expect(b.x + b.width).toBeLessThanOrEqual(page.viewportSize().width);
    expect(await page.evaluate(() => { const i = document.querySelector('.hs-island'); return i.scrollWidth - i.clientWidth; })).toBeLessThanOrEqual(1);
};

test('admin: saving, a wrong field, and a message that survives opening the next page', async ({ page }) => {
    await page.goto(`${ADMIN}/login`);
    await page.fill('#email', 'admin@demo.hellosquare.test');
    await page.fill('#password', STAFF_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(`**${ADMIN}`);

    // The page stays: dot first (the answer is held back a little), then the message, then nothing.
    await page.goto(`${ADMIN}/profile`);
    await page.route('**/livewire*/update', async (route) => { await new Promise((r) => setTimeout(r, 600)); await route.continue(); });
    await page.locator('.sticky-head .btn-primary').click();
    await expect(page.locator('.hs-island.on .hs-island-spin')).toBeVisible();
    await expect(island(page)).toHaveText('Profile saved.');
    await fits(page);
    await expect(island(page)).toBeHidden({ timeout: 8000 });

    // A wrong field.
    await page.goto(`${ADMIN}/employees/create`);
    await page.locator('.sticky-head .btn-primary').click();
    await expect(island(page)).toContainText('Not saved.');
    await fits(page);

    // The product form opens itself again after saving; the message comes along, once.
    await page.goto(`${ADMIN}/products`);
    await page.goto(await page.locator('a[href*="/products/"][href$="/edit"]').first().getAttribute('href'));
    await page.locator('.sticky-head .btn-primary').click();
    await expect(island(page)).toHaveText('Product saved.');
    await expect(page.locator('main .banner-note.good')).toHaveCount(0);
    await expect(page.locator('template[data-hs-flash]')).toHaveCount(0);
    await expect(island(page)).toBeHidden({ timeout: 8000 });
});

test('shop: a message shows with the cart link', async ({ page }) => {
    await page.goto('/');
    await page.evaluate(() => window.dispatchEvent(new CustomEvent('hs-toast', { detail: { message: 'Added to cart' } })));
    await expect(island(page)).toContainText('Added to cart');
    await expect(island(page).getByRole('link')).toHaveAttribute('href', /cart/);
    await fits(page);
});
