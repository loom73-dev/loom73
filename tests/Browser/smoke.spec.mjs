import { test, expect } from '@playwright/test';

test('homepage renders and initializes JavaScript without browser errors', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));

    const response = await page.goto('/');

    expect(response.status()).toBe(200);
    await expect(page.getByRole('main')).toBeVisible();
    await expect(
        page.getByRole('heading', { level: 1, name: 'Loom73', exact: true })
    ).toBeVisible();
    await expect(page.locator('html')).toHaveClass(/\bloom73-ready\b/);
    expect(errors).toEqual([]);
});

test('compiled stylesheets, JavaScript and logo are served with the expected content types', async ({ request }) => {
    const assets = [
        ['/css/main.min.css', /text\/css/],
        ['/css/theme-plain.min.css', /text\/css/],
        ['/js/index.min.js', /(?:application|text)\/javascript/],
        ['/assets/loom73.svg', /image\/svg\+xml/],
    ];

    for (const [path, contentType] of assets) {
        const response = await request.get(path);

        expect(response.status(), path).toBe(200);
        expect(response.headers()['content-type'], path).toMatch(contentType);
        expect((await response.body()).length, path).toBeGreaterThan(0);
    }
});

const missingRoutes = [
    '/this-page-does-not-exist',
    '/main/this-method-does-not-exist',
    '/components/this-method-does-not-exist',
];

for (const path of missingRoutes) {
    test(`unknown route returns the public 404 page: ${path}`, async ({ page }) => {
        const response = await page.goto(path);

        expect(response.status()).toBe(404);
        await expect(
            page.getByRole('heading', { level: 1, name: 'Page not found', exact: true })
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'Return to the homepage', exact: true })
        ).toBeVisible();
        await expect(page.locator('body')).not.toContainText('application/views/');
    });
}
