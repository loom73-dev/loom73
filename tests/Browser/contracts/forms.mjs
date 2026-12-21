import { test, expect } from '@playwright/test';

/**
 * Record validation events that bubble from this form to the document.
 * Reading the log after a submit also catches duplicate or conflicting events.
 */
export async function watchFormEvents(form) {
    const events = await form.evaluateHandle(element => {
        const log = [];

        for (const type of ['loom73:form-invalid', 'loom73:form-valid']) {
            document.addEventListener(type, event => {
                if (event.target === element) log.push(event.type);
            });
        }

        return log;
    });

    return () => events.jsonValue();
}

/**
 * Test a form.validate whose first invalid control is an empty required text field.
 * The field must have a dedicated error element with an ID.
 *
 * @param {object} options
 * @param {string} options.name Label used in the test report.
 * @param {string} options.url Page hosting the form.
 * @param {string} options.form CSS selector for the form.
 * @param {string} options.field Required field selector within the form.
 * @param {string} options.error Error element selector within the form.
 * @param {string} options.submit Submit control selector within the form.
 * @param {string} options.validValue Text used to correct the required field.
 */
export function defineFormTests({ name, url, form, field, error, submit, validValue }) {
    test.describe(`${name}: form validation contract`, () => {
        test('empty submission focuses the first invalid field and editing clears its error', async ({ page }) => {
            const response = await page.goto(url);

            expect(response.status()).toBe(200);

            const root = page.locator(form);
            const input = root.locator(field);
            const message = root.locator(error);

            await expect(root).toHaveJSProperty('noValidate', true);
            await expect(input).toHaveAccessibleName(/\S/);
            await expect(input).toHaveValue('');
            await expect(input).toHaveJSProperty('required', true);
            await expect(message).toHaveAttribute('id', /\S/);

            const errorId = await message.getAttribute('id');
            const events = await watchFormEvents(root);

            await root.locator(submit).click();

            expect(await events()).toEqual(['loom73:form-invalid']);
            await expect(input).toBeFocused();
            await expect(input).toHaveAttribute('aria-invalid', 'true');
            await expect(input).toHaveAttribute('aria-describedby', errorId);
            await expect(message).toBeVisible();
            await expect(message).toHaveText(/\S/);
            await expect(input).toHaveAccessibleDescription(/\S/);

            await input.fill(validValue);

            await expect(input).not.toHaveAttribute('aria-invalid', 'true');
            await expect(input).not.toHaveAttribute('aria-describedby', errorId);
            await expect(message).toBeEmpty();
        });
    });
}
