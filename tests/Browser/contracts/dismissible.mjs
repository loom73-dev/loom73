import { test, expect } from '@playwright/test';

/**
 * Verify that dismissing one message leaves the next one usable.
 *
 * Each selector must identify one distinct container with a single
 * data-dismiss button. Use stable selectors that survive sibling removal.
 *
 * @param {object} options
 * @param {string} options.name Label used in the test report.
 * @param {string} options.url Page hosting both messages.
 * @param {string} options.target CSS selector for the first message.
 * @param {string} options.neighbor CSS selector for the second message.
 */
export function defineDismissibleTests({ name, url, target, neighbor }) {
    test.describe(`${name}: dismissible contract`, () => {
        test('click removes only the selected message and Enter dismisses its neighbor', async ({ page }) => {
            const response = await page.goto(url);

            expect(response.status()).toBe(200);

            const first = page.locator(target);
            const second = page.locator(neighbor);
            const firstButton = first.locator('[data-dismiss]');
            const secondButton = second.locator('[data-dismiss]');

            await expect(first).toBeVisible();
            await expect(second).toBeVisible();
            await expect(firstButton).toHaveAccessibleName(/\S/);
            await expect(secondButton).toHaveAccessibleName(/\S/);

            await firstButton.click();

            await expect(first).toHaveCount(0);
            await expect(second).toBeVisible();

            await secondButton.focus();
            await expect(secondButton).toBeFocused();
            await page.keyboard.press('Enter');

            await expect(second).toHaveCount(0);
        });
    });
}
