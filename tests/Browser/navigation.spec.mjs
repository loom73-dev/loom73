import { test, expect } from '@playwright/test';
import { defineNavigationTests } from './contracts/navigation.mjs';

/**
 * Instance-specific target for the reusable responsive-navigation contract.
 */
const mainNavigation = {
    name: 'Main navigation',
    url: '/components',
    container: '#main-header',
    mobileViewport: { width: 390, height: 844 },
    desktopViewport: { width: 1280, height: 800 },
};

defineNavigationTests(mainNavigation);

/**
 * These checks describe the pages and dropdown supplied by the Loom73 blueprint.
 */
test.describe('Loom73 demo desktop navigation', () => {
    test.use({ viewport: mainNavigation.desktopViewport });

    test('submenu stays usable when moving from its trigger to a link', async ({ page }) => {
        await page.goto('/');

        const root = page.locator(mainNavigation.container);
        const panel = root.getByRole('navigation', { name: 'Main navigation', exact: true });
        const components = panel.getByRole('link', { name: 'Components', exact: true });
        const tables = panel.getByRole('link', { name: 'Tables', exact: true });

        await expect(panel).toBeVisible();
        await expect(root.locator('[data-nav-toggle]')).toBeHidden();

        await components.hover();
        await expect(tables).toBeVisible();

        const target = await tables.boundingBox();
        expect(target).not.toBeNull();

        await page.mouse.move(
            target.x + target.width / 2,
            target.y + target.height / 2,
            { steps: 10 }
        );

        await expect(tables).toBeVisible();
        await tables.click();

        await expect(page).toHaveURL(/\/components\/tables$/);
        await expect(
            page.getByRole('heading', { level: 1, name: 'Loom73 Tables Example', exact: true })
        ).toBeVisible();
    });
});

test.describe('Loom73 demo navigation at a narrow viewport', () => {
    test.use({ viewport: mainNavigation.mobileViewport });

    test('a same-page link closes the menu without reloading the document', async ({ page }) => {
        const response = await page.goto(mainNavigation.url);

        expect(response.status()).toBe(200);

        const root = page.locator(mainNavigation.container);
        const toggle = root.locator('[data-nav-toggle]');
        const panel = root.locator('[data-nav-panel]');

        await toggle.click();
        await expect(panel).toBeVisible();

        await panel.getByRole('link', { name: 'UI Utilities', exact: true }).click();

        await expect(page).toHaveURL(/\/components#ui-utilities$/);
        await expect(panel).toBeHidden();
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    });
});
