import { test, expect } from '@playwright/test';
import { defineFormTests, watchFormEvents } from './contracts/forms.mjs';

const url = '/components/forms';
const form = '#frontend-validation-example';
const submit = 'button[type="submit"]';

defineFormTests({
    name: 'Frontend validation example',
    url,
    form,
    submit,
    field: '#example-name',
    error: '#example-name-error',
    validValue: 'Ada',
});

test.describe('Loom73 demo form', () => {
    test.beforeEach(async ({ page }) => {
        const response = await page.goto(url);

        expect(response.status()).toBe(200);
        await expect(page.locator(form)).toHaveJSProperty('noValidate', true);
    });

    test('a short name and malformed email show separate errors', async ({ page }) => {
        const root = page.locator(form);
        const name = root.getByLabel('Name', { exact: true });
        const email = root.getByLabel('Email');

        await name.fill('A');
        await email.fill('invalid');
        await root.locator(submit).click();

        await expect(name).toBeFocused();
        await expect(name).toHaveAccessibleDescription(/at least 2 characters/);
        await expect(email).toHaveAccessibleDescription(/email is invalid/);

        await name.fill('Ada');
        await expect(email).toHaveAttribute('aria-invalid', 'true');
        await root.locator(submit).click();
        await expect(email).toBeFocused();
    });

    test('mismatched passwords invalidate confirmation until corrected', async ({ page }) => {
        const root = page.locator(form);
        const confirmation = root.locator('[data-password-confirm]');

        await root.getByLabel('Name', { exact: true }).fill('Ada');
        await root.getByLabel('Email').fill('ada@example.com');
        await root.locator('[data-password]').fill('Example-123');
        await confirmation.fill('Example-456');
        await root.locator(submit).click();

        await expect(confirmation).toBeFocused();
        await expect(confirmation).toHaveAttribute('aria-invalid', 'true');
        await expect(confirmation).toHaveAccessibleDescription(/passwords don't match/i);
        await expect(page.locator('#frontend-validation-status')).toBeEmpty();

        await confirmation.fill('Example-123');

        await expect(confirmation).not.toHaveAttribute('aria-invalid', 'true');
        await expect(root.locator('#example-password-confirm-error')).toBeEmpty();
        expect(await confirmation.evaluate(field => field.validity.valid)).toBe(true);
    });

    test('valid input announces success locally and editing clears it', async ({ page }) => {
        const root = page.locator(form);
        const status = page.locator('#frontend-validation-status');
        const events = await watchFormEvents(root);
        const requests = [];

        // Block and report attempts to submit the example, including a native GET.
        await page.route('**/*', route => {
            const request = route.request();

            if (request.isNavigationRequest() || ['fetch', 'xhr', 'ping'].includes(request.resourceType())) {
                requests.push(request.resourceType());
                return route.abort();
            }

            return route.continue();
        });

        await root.getByLabel('Name', { exact: true }).fill('Ada');
        await root.getByLabel('Email').fill('ada@example.com');
        await root.locator('[data-password]').fill('Example-123');
        await root.locator('[data-password-confirm]').fill('Example-123');
        await expect(status).toBeEmpty();
        await root.locator(submit).click();

        expect(await events()).toEqual(['loom73:form-valid']);
        await expect(status).toHaveRole('status');
        await expect(status).toHaveAttribute('aria-live', 'polite');
        await expect(status).toBeVisible();
        await expect(status).toHaveText('Form valid. No data was sent or stored.');

        await root.getByLabel('Name', { exact: true }).fill('Ada Lovelace');
        await expect(status).toBeEmpty();
        expect(requests).toEqual([]);
    });
});
