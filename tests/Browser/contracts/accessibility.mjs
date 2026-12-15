import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

const wcag = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/**
 * Scan the current page after the caller has asserted the intended UI state.
 * Keep best practices and inconclusive checks visible in the Playwright report.
 *
 * @param {import('@playwright/test').Page} page
 */
export async function checkAccessibility(page) {
    await page.evaluate(async () => { await document.fonts.ready; });

    const { violations, incomplete } = await new AxeBuilder({ page })
        .withTags([...wcag, 'best-practice'])
        .analyze();

    const failures = violations.filter(rule => rule.tags.some(tag => wcag.includes(tag)));
    const advisories = violations.filter(rule => !failures.includes(rule));

    if (violations.length || incomplete.length) {
        await test.info().attach('axe-results.json', {
            body: JSON.stringify({ failures, advisories, incomplete }, null, 2),
            contentType: 'application/json',
        });
    }

    if (advisories.length || incomplete.length) {
        test.info().annotations.push({
            type: 'axe-review',
            description: [
                ...advisories.map(rule => rule.id),
                ...incomplete.map(rule => `${rule.id} (incomplete)`),
            ].join(', '),
        });
    }

    const issues = failures.flatMap(rule => rule.nodes.map(node =>
        `${rule.id} | ${node.target.join(' ')}\n${node.failureSummary}\n${rule.helpUrl}`
    ));

    expect(issues, 'Accessibility violations detected by axe').toEqual([]);
}
