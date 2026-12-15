import { test, expect } from '@playwright/test';
import { defineDismissibleTests } from './contracts/dismissible.mjs';

const url = '/components';

defineDismissibleTests({
    name: 'Flash messages',
    url,
    target: '.dismissables .flash--success',
    neighbor: '.dismissables .flash--error',
});

test.describe('Dismissible target selection', () => {
    test.beforeEach(async ({ page }) => {
        const response = await page.goto(url);

        expect(response.status()).toBe(200);
        await expect(page.locator('html')).toHaveClass(/\bloom73-ready\b/);

        // Add nested messages after initialization to exercise event delegation.
        await page.evaluate(() => {
            document.body.insertAdjacentHTML('beforeend', `
                <div id="dismiss-fixture" data-dismissible>
                    <p>Keep this message.</p>
                    <section class="notice">
                        <p>Scheduled maintenance.</p>
                        <div data-dismissible>
                            <p>Maintenance details.</p>
                            <div>
                                <button type="button" data-dismiss>Close details</button>
                                <button type="button" data-dismiss=".notice">Close notice</button>
                            </div>
                        </div>
                    </section>
                </div>
            `);
        });
    });

    test('an explicit selector takes precedence over a closer marked container', async ({ page }) => {
        const fixture = page.locator('#dismiss-fixture');
        const notice = fixture.locator('.notice');

        await expect(notice).toBeVisible();
        await fixture.getByRole('button', { name: 'Close notice' }).click();

        await expect(notice).toHaveCount(0);
        await expect(fixture).toBeVisible();
    });

    test('the nearest marked container is removed even when the button is nested', async ({ page }) => {
        const fixture = page.locator('#dismiss-fixture');
        const details = fixture.locator('.notice [data-dismissible]');

        await expect(details).toBeVisible();
        await fixture.getByRole('button', { name: 'Close details' }).click();

        await expect(details).toHaveCount(0);
        await expect(fixture.locator('.notice')).toBeVisible();
    });
});
