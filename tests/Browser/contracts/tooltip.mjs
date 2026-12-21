import { test, expect } from '@playwright/test';

function elements(page, triggerSelector) {
    return {
        trigger: page.locator(triggerSelector),
        tooltip: page.locator('[role="tooltip"]'),
    };
}

async function descriptionIds(trigger) {
    return ((await trigger.getAttribute('aria-describedby')) ?? '')
        .split(/\s+/)
        .filter(Boolean);
}

async function snapshot(trigger) {
    return {
        text: (await trigger.getAttribute('data-tooltip')).trim(),
        descriptions: await descriptionIds(trigger),
    };
}

async function expectTooltipOpen(trigger, tooltip, before) {
    await expect(tooltip).toBeVisible();
    await expect(tooltip).toBeInViewport();
    await expect(tooltip).toHaveJSProperty('textContent', before.text);

    const tooltipId = await tooltip.getAttribute('id');
    expect(tooltipId).toBeTruthy();

    const descriptions = await descriptionIds(trigger);
    expect(descriptions).toEqual(expect.arrayContaining([
        ...before.descriptions,
        tooltipId,
    ]));
    expect(descriptions.filter(id => id === tooltipId)).toHaveLength(1);
}

/**
 * Register the shared-tooltip behavior for a selected Loom73 trigger.
 *
 * The trigger must be keyboard-focusable and provide non-empty data-tooltip text.
 * The page must contain the single shared element with role="tooltip".
 *
 * @param {object} options
 * @param {string} options.name Label used in the test report.
 * @param {string} options.url Page hosting the trigger.
 * @param {string} options.trigger CSS selector identifying one tooltip trigger.
 */
export function defineTooltipTests({ name, url, trigger: triggerSelector }) {
    test.describe(`${name}: tooltip contract`, () => {
        test.beforeEach(async ({ page }) => {
            const response = await page.goto(url);

            expect(response.status()).toBe(200);

            const { trigger, tooltip } = elements(page, triggerSelector);

            await expect(trigger).toHaveCount(1);
            await expect(trigger).toHaveAttribute('data-tooltip', /\S/);
            await expect(trigger).toHaveAccessibleName(/\S/);
            await expect(tooltip).toHaveCount(1);
            await expect(tooltip).toBeHidden();
        });

        test('pointer hover shows plain text and leaving restores the previous descriptions', async ({ page }) => {
            const { trigger, tooltip } = elements(page, triggerSelector);
            const before = await snapshot(trigger);

            await trigger.hover();
            await expectTooltipOpen(trigger, tooltip, before);
            await expect(tooltip).not.toBeFocused();

            await page.mouse.move(0, 0);

            await expect(tooltip).toBeHidden();
            await expect.poll(() => descriptionIds(trigger)).toEqual(before.descriptions);
        });

        test('keyboard focus shows the tooltip and Escape closes it without moving focus', async ({ page }) => {
            const { trigger, tooltip } = elements(page, triggerSelector);
            const before = await snapshot(trigger);

            await trigger.focus();

            await expectTooltipOpen(trigger, tooltip, before);
            await expect(trigger).toBeFocused();

            await page.keyboard.press('Escape');

            await expect(tooltip).toBeHidden();
            await expect(trigger).toBeFocused();
            await expect.poll(() => descriptionIds(trigger)).toEqual(before.descriptions);
        });
    });
}
