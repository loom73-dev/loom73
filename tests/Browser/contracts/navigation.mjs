import { test, expect } from '@playwright/test';

function elements(page, container) {
    const root = page.locator(container);

    return {
        root,
        toggle: root.locator('[data-nav-toggle]'),
        panel: root.locator('[data-nav-panel]'),
    };
}

/**
 * Register the responsive-navigation behavior shared by Loom73 applications.
 *
 * The container selects one [data-responsive-nav] wrapper owning a toggle and panel.
 * The panel must contain at least one visible link for the keyboard-focus check.
 *
 * @param {object} options
 * @param {string} options.name Label used in the test report.
 * @param {string} options.url Page hosting the navigation.
 * @param {string} options.container CSS selector for the navigation wrapper.
 * @param {{width: number, height: number}} options.mobileViewport Viewport below the breakpoint.
 * @param {{width: number, height: number}} options.desktopViewport Viewport above the breakpoint.
 */
export function defineNavigationTests({
                                          name,
                                          url,
                                          container,
                                          mobileViewport,
                                          desktopViewport,
                                      }) {
    test.describe(`${name}: responsive navigation contract`, () => {
        test.use({ viewport: mobileViewport });

        test.beforeEach(async ({ page }) => {
            const response = await page.goto(url);

            expect(response.status()).toBe(200);

            const { root, toggle, panel } = elements(page, container);

            await expect(root).toHaveCount(1);
            await expect(root).toHaveAttribute('data-responsive-nav', /.*/);
            await expect(toggle).toHaveCount(1);
            await expect(panel).toHaveCount(1);
            await expect(toggle).toHaveAccessibleName(/\S/);

            const panelId = await panel.getAttribute('id');

            expect(panelId).toBeTruthy();
            await expect(toggle).toHaveAttribute('aria-controls', panelId);
        });

        test('keyboard activation opens the menu and Escape restores focus', async ({ page }) => {
            const { toggle, panel } = elements(page, container);

            await expect(toggle).toBeVisible();
            await expect(toggle).toHaveAttribute('aria-expanded', 'false');
            await expect(panel).toBeHidden();

            await toggle.focus();
            await page.keyboard.press('Enter');

            await expect(toggle).toHaveAttribute('aria-expanded', 'true');
            await expect(panel).toBeVisible();

            const link = panel.getByRole('link').first();

            await expect(link).toBeVisible();
            await link.focus();
            await page.keyboard.press('Escape');

            await expect(toggle).toHaveAttribute('aria-expanded', 'false');
            await expect(panel).toBeHidden();
            await expect(toggle).toBeFocused();
        });

        test('resizing resets the menu state and preserves desktop visibility', async ({ page }) => {
            const { toggle, panel } = elements(page, container);

            await toggle.click();
            await expect(toggle).toHaveAttribute('aria-expanded', 'true');

            await page.setViewportSize(desktopViewport);

            await expect(toggle).toBeHidden();
            await expect(toggle).toHaveAttribute('aria-expanded', 'false');
            await expect(panel).toBeVisible();

            await page.setViewportSize(mobileViewport);

            await expect(toggle).toBeVisible();
            await expect(toggle).toHaveAttribute('aria-expanded', 'false');
            await expect(panel).toBeHidden();
        });
    });
}
