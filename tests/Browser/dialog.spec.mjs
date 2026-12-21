import { defineDialogTests } from './contracts/dialog.mjs';

defineDialogTests({
    name: 'Example dialog',
    url: '/components',
    dialog: '#example-dialog',
    opener: '[data-dialog-open="example-dialog"]',
});
