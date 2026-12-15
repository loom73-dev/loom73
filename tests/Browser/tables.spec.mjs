import { test, expect } from '@playwright/test';
import { defineTableTests, tableElements } from './contracts/tables.mjs';

const url = '/components/tables';
const tableId = 'authors-table';

defineTableTests({
    name: 'Authors',
    url,
    tableId,
    pageSize: 10,
    sorts: [
        {
            heading: 'Surname',
            ascending: ['Almeida', 'Andersen', 'Bennett'],
            descending: ['West', 'Wallace', 'Turner'],
        },
        {
            heading: 'Papers published',
            ascending: ['1', '2', '3'],
            descending: ['31', '29', '28'],
        },
        {
            heading: 'Registration date',
            ascending: ['28 Mar 2016', '7 Jun 2016', '14 Nov 2016'],
            descending: ['9 May 2025', '12 Jan 2025', '19 Sep 2024'],
        },
    ],
});

test.describe('Loom73 authors search', () => {
    test.beforeEach(async ({ page }) => {
        const response = await page.goto(url);

        expect(response.status()).toBe(200);
    });

    test('search ignores case, accents and surrounding spaces and handles no matches', async ({ page }) => {
        const { search, visibleRows, pagination, status, next } = tableElements(page, tableId);

        await expect(search).toHaveAccessibleName('Search authors');
        await next.click();
        await expect(status).toHaveText('Page 2 of 5');

        await search.fill('  FérREiRa  ');
        await expect(visibleRows).toHaveCount(1);
        await expect(visibleRows).toContainText('Lucia');
        await expect(pagination).toBeHidden();

        await search.fill('no-such-author');
        await expect(visibleRows).toHaveCount(0);
        await expect(pagination).toBeHidden();

        await search.clear();
        await expect(status).toHaveText('Page 1 of 5');
        await expect(visibleRows).toHaveCount(10);
        await expect(visibleRows.first()).toContainText('Amelia');
    });

    test('filtering preserves the sort and changing columns resets the active heading', async ({ page }) => {
        const { table, search, visibleRows, next, status } = tableElements(page, tableId);
        const id = table.locator('th').filter({ hasText: /^\s*ID\s*$/ });
        const surname = table.locator('th').filter({ hasText: /^\s*Surname\s*$/ });

        await id.getByRole('button').click();
        await id.getByRole('button').click();
        await expect(id).toHaveAttribute('aria-sort', 'descending');
        await next.click();

        // 28 authors registered between 2020 and 2025.
        await search.fill('202');
        await expect(status).toHaveText('Page 1 of 3');
        await expect(visibleRows.locator('td:first-child')).toHaveText([
            '42', '41', '40', '38', '37', '35', '33', '32', '30', '28',
        ]);

        await next.click();
        await expect(status).toHaveText('Page 2 of 3');
        await surname.getByRole('button').click();

        await expect(id).toHaveAttribute('aria-sort', 'none');
        await expect(surname).toHaveAttribute('aria-sort', 'ascending');
        await expect(status).toHaveText('Page 1 of 3');
        await expect(visibleRows.first()).toContainText('Brooks');
    });
});
