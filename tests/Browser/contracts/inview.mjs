import { test, expect } from '@playwright/test';

async function openExample(page, url, selector) {
    const response = await page.goto(url);

    expect(response.status()).toBe(200);

    const target = page.locator(selector);
    const content = target.locator(':scope > *').first();

    await expect(target).toHaveCount(1);
    await expect(target).toHaveAttribute('data-inview', /(?:^|\s)is-visible(?:\s|$)/);
    await expect(target).not.toBeInViewport();
    await expect(content).toBeAttached();

    return { target, content };
}

async function reveal(target) {
    await target.evaluate(element => {
        element.scrollIntoView({ block: 'center', behavior: 'instant' });
    });
    await expect(target).toBeInViewport();
    await expect(target).toContainClass('is-visible');
}

async function expectReadable(content) {
    await expect(content).toBeVisible();
    await expect(content).toHaveCSS('opacity', '1');
}

/**
 * Test the default Loom73 InView styles on a target below the fold.
 * Its first direct child must be visible once revealed.
 *
 * @param {object} options
 * @param {string} options.name Label used in the test report.
 * @param {string} options.url Page hosting the target.
 * @param {string} options.target CSS selector identifying one InView element.
 * @param {{width: number, height: number}} options.viewport Initial viewport.
 */
export function defineInViewTests({ name, url, target: selector, viewport }) {
    test.describe(`${name}: InView contract`, () => {
        test.use({ viewport, reducedMotion: 'no-preference' });

        test('content starts transparent and stays revealed after leaving the viewport', async ({ page }) => {
            const { target, content } = await openExample(page, url, selector);

            await expect(target).not.toContainClass('is-visible');
            await expect(content).toHaveCSS('opacity', '0');

            await reveal(target);
            await expectReadable(content);

            await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
            await expect(target).not.toBeInViewport();
            await expect(target).toContainClass('is-visible');
            await expectReadable(content);
        });

        test('reduced motion keeps content readable without animation', async ({ page }) => {
            await page.emulateMedia({ reducedMotion: 'reduce' });
            const { target, content } = await openExample(page, url, selector);

            await expect(target).not.toContainClass('is-visible');
            await expectReadable(content);
            await expect(content).toHaveCSS('transform', 'none');

            await reveal(target);
            await expect(content).toHaveCSS('animation-name', 'none');
            await expect(content).toHaveCSS('transform', 'none');
            await expectReadable(content);
        });

        test('without IntersectionObserver content is revealed before scrolling', async ({ page }) => {
            await page.addInitScript(() => { delete window.IntersectionObserver; });
            const { target, content } = await openExample(page, url, selector);

            await expect(target).toContainClass('is-visible');
            await expectReadable(content);
        });

        test.describe('without JavaScript', () => {
            test.use({ javaScriptEnabled: false });

            test('content remains readable', async ({ page }) => {
                const { content } = await openExample(page, url, selector);

                await expectReadable(content);
            });
        });
    });
}
