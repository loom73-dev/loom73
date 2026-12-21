import { defineTooltipTests } from './contracts/tooltip.mjs';

defineTooltipTests({
    name: 'Example tooltip',
    url: '/components',
    trigger: '[data-tooltip]',
});
