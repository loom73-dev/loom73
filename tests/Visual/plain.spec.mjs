import { test, expect } from '@playwright/test';

test.use({ reducedMotion: 'reduce', colorScheme: 'light', deviceScaleFactor: 1 });

test.beforeEach(async ({ page }) => {
    const response = await page.goto('/');

    expect(response.status()).toBe(200);
    await expect(page.locator('html')).toContainClass('loom73-ready');
    await expect(page.locator('link[rel="stylesheet"][href*="theme-plain.min.css"]')).toHaveCount(1);
    await page.evaluate(async () => { await document.fonts.ready; });
});

test.describe('Plain desktop', () => {
    test.use({ viewport: { width: 1280, height: 800 } });

    test('homepage introduction', async ({ page }) => {
        const heading = page.getByRole('heading', { level: 1, name: 'Loom73', exact: true });
        const intro = page.locator('main > section').filter({ has: heading });

        await expect(intro).toBeVisible();
        await intro.locator('img').evaluate(image => image.decode());
        await expect(page).toHaveScreenshot('home-desktop.png', { animations: 'disabled' });
    });
});

test.describe('Plain mobile', () => {
    test.use({ viewport: { width: 390, height: 844 } });

    test('expanded navigation', async ({ page }) => {
        const header = page.locator('#main-header');
        const toggle = header.locator('[data-nav-toggle]');

        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await expect(header.locator('[data-nav-panel]')).toBeVisible();
        await expect(page).toHaveScreenshot('mobile-navigation.png', { animations: 'disabled' });
    });
});
