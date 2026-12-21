import { test, expect } from '@playwright/test';

/**
 * Locate a table and its external controls by the table ID, without the #.
 */
export function tableElements(page, tableId) {
    const table = page.locator(`table[data-table][id="${tableId}"]`);
    const pagination = page.locator(`[data-table-pagination="#${tableId}"]`);

    return {
        table,
        rows: table.locator('tbody > tr'),
        visibleRows: table.locator('tbody > tr:visible'),
        search: page.locator(`[data-table-search="#${tableId}"]`),
        pagination,
        previous: pagination.locator('[data-table-page="previous"]'),
        next: pagination.locator('[data-table-page="next"]'),
        status: pagination.locator('[aria-live="polite"]'),
    };
}

/**
 * Test a paginated table with at least two pages and stable initial rows.
 * Each sort case supplies the first displayed values expected in each direction.
 *
 * @param {object} options
 * @param {string} options.name Label used in the test report.
 * @param {string} options.url Page hosting the table.
 * @param {string} options.tableId Table ID without the leading #.
 * @param {number} options.pageSize Expected number of rows on a full page.
 * @param {{heading: string, ascending: string[], descending: string[]}[]} [options.sorts]
 */
export function defineTableTests({ name, url, tableId, pageSize, sorts = [] }) {
    test.describe(`${name}: table contract`, () => {
        test.beforeEach(async ({ page }) => {
            const response = await page.goto(url);

            expect(response.status()).toBe(200);
            await expect(tableElements(page, tableId).table).toBeVisible();
        });

        test('pagination visits every row in order and stops at both ends', async ({ page }) => {
            const { rows, visibleRows, previous, next, status } = tableElements(page, tableId);
            const original = await rows.allTextContents();
            const pages = Math.ceil(original.length / pageSize);

            expect(pages).toBeGreaterThan(1);
            await expect(previous).toBeDisabled();

            for (let index = 0; index < pages; index++) {
                if (index > 0) await next.click();

                const start = index * pageSize;
                await expect(visibleRows).toHaveText(original.slice(start, start + pageSize));
                await expect(status).toHaveText(`Page ${index + 1} of ${pages}`);
            }

            await expect(next).toBeDisabled();
            await previous.click();

            const start = (pages - 2) * pageSize;
            await expect(visibleRows).toHaveText(original.slice(start, start + pageSize));
            await expect(next).toBeEnabled();
        });

        for (const { heading, ascending, descending } of sorts) {
            test(`${heading} sorts the whole table in both directions`, async ({ page }) => {
                const { table, visibleRows, next, previous } = tableElements(page, tableId);
                const header = table.locator('thead th').filter({
                    has: page.getByText(heading, { exact: true }),
                });
                const button = header.getByRole('button');
                const column = await header.evaluate(cell => cell.cellIndex + 1);
                const cells = visibleRows.locator(`td:nth-child(${column})`);

                await expect(header).toHaveAttribute('aria-sort', 'none');
                await next.click();
                await expect(previous).toBeEnabled();

                for (const [direction, values] of Object.entries({ ascending, descending })) {
                    await button.click();

                    await expect(previous).toBeDisabled();
                    await expect(header).toHaveAttribute('aria-sort', direction);
                    for (const [index, value] of values.entries()) {
                        await expect(cells.nth(index)).toHaveText(value);
                    }
                }
            });
        }

        test.describe('without JavaScript', () => {
            test.use({ javaScriptEnabled: false });

            test('all original rows remain readable', async ({ page }) => {
                const { rows, visibleRows } = tableElements(page, tableId);
                const total = await rows.count();

                expect(total).toBeGreaterThan(pageSize);
                await expect(visibleRows).toHaveCount(total);
            });
        });
    });
}
