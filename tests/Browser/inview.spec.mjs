import { test, expect } from '@playwright/test';
import { defineInViewTests } from './contracts/inview.mjs';

defineInViewTests({
    name: 'Example figure',
    url: '/components',
    target: '.in-view-wrapper [data-inview]',
    viewport: { width: 390, height: 844 },
});

test('InView elements with identical options reveal independently', async ({ page }) => {
    // Serve both targets before the real bundle scans the DOM at startup.
    await page.route('**/__inview', route => route.fulfill({
        contentType: 'text/html',
        body: `<!doctype html>
            <html lang="en">
                <head>
                    <title>InView</title>
                    <link rel="stylesheet" href="/css/main.min.css">
                    <script type="module" src="/js/index.min.js"></script>
                </head>
                <body>
                    <div id="first" data-inview="is-visible first-ready"><p>First</p></div>
                    <div style="height: 200vh"></div>
                    <div id="second" data-inview="is-visible second-ready"><p>Second</p></div>
                </body>
            </html>`,
    }));

    await page.goto('/__inview');

    const first = page.locator('#first');
    const second = page.locator('#second');

    await expect(first).toBeInViewport();
    await expect(first).toContainClass('is-visible first-ready');
    await expect(first.locator('p')).toHaveCSS('opacity', '1');
    await expect(second).not.toBeInViewport();
    await expect(second).not.toContainClass('is-visible');
    await expect(second.locator('p')).toHaveCSS('opacity', '0');

    await second.scrollIntoViewIfNeeded();

    await expect(second).toBeInViewport();
    await expect(second).toContainClass('is-visible second-ready');
    await expect(second.locator('p')).toHaveCSS('opacity', '1');
    await expect(first).not.toBeInViewport();
    await expect(first).toContainClass('is-visible first-ready');
});
