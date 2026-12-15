import { test, expect } from '@playwright/test';

function elements(page, dialogSelector, openerSelector) {
    const dialog = page.locator(dialogSelector);

    return {
        dialog,
        opener: page.locator(openerSelector),
        close: dialog.locator('[data-dialog-close]').first(),
    };
}

async function expectModalOpen(dialog) {
    await expect(dialog).toBeVisible();
    await expect(dialog).toHaveJSProperty('open', true);
    await expect(dialog).toHaveAccessibleName(/\S/);
    expect(await dialog.evaluate(element => element.matches(':modal'))).toBe(true);
    expect(await dialog.evaluate(
        element => element.contains(document.activeElement)
    )).toBe(true);
}

/**
 * Register the native-dialog behavior shared by Loom73 applications.
 *
 * The selectors identify one dialog and one opener. The first matching
 * data-dialog-close control is used to verify explicit closing.
 *
 * @param {object} options
 * @param {string} options.name Label used in the test report.
 * @param {string} options.url Page hosting the dialog.
 * @param {string} options.dialog CSS selector for the native dialog.
 * @param {string} options.opener CSS selector for its opening button.
 */
export function defineDialogTests({ name, url, dialog: dialogSelector, opener: openerSelector }) {
    test.describe(`${name}: dialog contract`, () => {
        test.beforeEach(async ({ page }) => {
            const response = await page.goto(url);

            expect(response.status()).toBe(200);

            const { dialog, opener, close } = elements(page, dialogSelector, openerSelector);

            await expect(dialog).toHaveCount(1);
            await expect(dialog).toHaveJSProperty('tagName', 'DIALOG');
            await expect(opener).toHaveCount(1);
            await expect(opener).toHaveAccessibleName(/\S/);
            await expect(close).toHaveCount(1);

            const dialogId = await dialog.getAttribute('id');

            expect(dialogId).toBeTruthy();
            await expect(opener).toHaveAttribute('data-dialog-open', dialogId);
            await expect(close).toHaveAttribute('data-dialog-close', dialogId);
        });

        test('pointer activation opens a named modal and its close control dismisses it', async ({ page }) => {
            const { dialog, opener, close } = elements(page, dialogSelector, openerSelector);

            await expect(dialog).toBeHidden();
            await expect(dialog).toHaveJSProperty('open', false);

            await opener.focus();
            await opener.click();
            await expectModalOpen(dialog);
            await expect(close).toHaveAccessibleName(/\S/);

            await close.click();

            await expect(dialog).toBeHidden();
            await expect(dialog).toHaveJSProperty('open', false);
            await expect(opener).toBeFocused();
        });

        test('keyboard activation opens the modal and Escape restores focus', async ({ page }) => {
            const { dialog, opener } = elements(page, dialogSelector, openerSelector);

            await opener.focus();
            await page.keyboard.press('Enter');
            await expectModalOpen(dialog);

            await page.keyboard.press('Escape');

            await expect(dialog).toBeHidden();
            await expect(dialog).toHaveJSProperty('open', false);
            await expect(opener).toBeFocused();
        });
    });
}
