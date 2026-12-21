import { test, expect } from '@playwright/test';
import { checkAccessibility } from './contracts/accessibility.mjs';

const pages = [
    '/',
    '/main/architecture',
    '/main/technical-requirements',
    '/components',
    '/components/shuttle',
    '/components/stitch-icons',
    '/components/forms',
    '/components/tables',
    '/this-page-does-not-exist',
];

async function open(page, path) {
    const response = await page.goto(path);

    expect(response.status()).toBe(path === '/this-page-does-not-exist' ? 404 : 200);
    await expect(page.getByRole('main')).toBeVisible();
}

test.describe('Public page accessibility', () => {
    test.use({ reducedMotion: 'reduce' });

    for (const path of pages) {
        test(path, async ({ page }) => {
            await open(page, path);
            await checkAccessibility(page);
        });
    }

    test('expanded mobile navigation', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await open(page, '/components');
        await page.locator('#main-header [data-nav-toggle]').click();
        await expect(page.locator('#main-header [data-nav-panel]')).toBeVisible();
        await checkAccessibility(page);
    });

    test('desktop submenu', async ({ page }) => {
        await open(page, '/');
        const panel = page.locator('#main-header [data-nav-panel]');

        await panel.getByRole('link', { name: 'Components', exact: true }).hover();
        await expect(panel.getByRole('link', { name: 'Tables', exact: true })).toBeVisible();
        await checkAccessibility(page);
    });

    test('open dialog', async ({ page }) => {
        await open(page, '/components');
        await page.locator('[data-dialog-open="example-dialog"]').click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await checkAccessibility(page);
    });

    test('tooltip on focus', async ({ page }) => {
        await open(page, '/components');
        await page.locator('[data-tooltip]').focus();
        await expect(page.getByRole('tooltip')).toBeVisible();
        await checkAccessibility(page);
    });

    test('invalid form feedback', async ({ page }) => {
        await open(page, '/components/forms');
        const form = page.locator('#frontend-validation-example');

        await form.locator('button[type="submit"]').click();
        await expect(form.locator('[aria-invalid="true"]')).toHaveCount(4);
        await checkAccessibility(page);
    });

    test('valid form feedback', async ({ page }) => {
        await open(page, '/components/forms');
        const form = page.locator('#frontend-validation-example');

        // Keep this demo check local even if native form submission regresses.
        await page.route('**/*', route => {
            const request = route.request();
            return request.isNavigationRequest() || ['fetch', 'xhr', 'ping'].includes(request.resourceType())
                ? route.abort()
                : route.continue();
        });

        await form.getByLabel('Name', { exact: true }).fill('Ada');
        await form.getByLabel('Email').fill('ada@example.com');
        await form.locator('[data-password]').fill('Example-123');
        await form.locator('[data-password-confirm]').fill('Example-123');
        await form.locator('button[type="submit"]').click();
        await expect(page.locator('#frontend-validation-status')).toHaveText(/Form valid/);
        await checkAccessibility(page);
    });

    test('sorted and filtered table on page two', async ({ page }) => {
        await open(page, '/components/tables');
        await page.locator('#authors-search').fill('202');
        await page.locator('#authors-table [data-table-sort="date"]').click();
        const pager = page.locator('[data-table-pagination="#authors-table"]');

        await pager.locator('[data-table-page="next"]').click();
        await expect(pager).toContainText('Page 2 of 3');
        await checkAccessibility(page);
    });
});

test('InView content after reveal', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page, '/components');
    const target = page.locator('.in-view-wrapper [data-inview]');

    await target.evaluate(element => element.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await expect(target).toContainClass('is-visible');
    await expect(target.locator('figure')).toHaveCSS('opacity', '1');
    await checkAccessibility(page);
});
