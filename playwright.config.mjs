import { defineConfig, devices } from '@playwright/test';
import { readFileSync, realpathSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseEnv } from 'node:util';

const projectRoot = path.dirname(fileURLToPath(import.meta.url));
const externalBaseURL = process.env.LOOM73_TEST_BASE_URL;
const baseURL = externalBaseURL || 'http://127.0.0.1:8173';
let serverRoot = projectRoot;
let serverEnvironment = { LOOM73_THEME: 'plain' };

/**
 * Require explicit test credentials when serving a disposable CI instance.
 */
function requiredTestValue(name, allowEmpty = false) {
    const value = process.env[name];

    if (value === undefined || (!allowEmpty && value === '')) {
        throw new Error(`Missing test environment variable: ${name}`);
    }

    return value;
}

if (!externalBaseURL && process.env.LOOM73_TEST_INSTANCE) {
    serverRoot = realpathSync(process.env.LOOM73_TEST_INSTANCE);
    const temporaryRoot = realpathSync(process.env.RUNNER_TEMP || tmpdir());

    if (
        path.dirname(serverRoot) !== temporaryRoot ||
        !path.basename(serverRoot).startsWith('loom73-install-')
    ) {
        throw new Error('A disposable loom73-install-* instance is required.');
    }

    if (
        process.env.LOOM73_TEST_MYSQL !== '1' ||
        requiredTestValue('LOOM73_TEST_DB_NAME') !== 'loom73_test'
    ) {
        throw new Error('CI browser tests require the dedicated loom73_test database.');
    }

    const defaults = parseEnv(
        readFileSync(path.join(serverRoot, 'config', 'example.env'), 'utf8')
    );

    for (const key of Object.keys(defaults)) {
        if (defaults[key] === '') {
            defaults[key] = 'test-value';
        }
    }

    serverEnvironment = {
        ...defaults,
        APPURL: baseURL,
        SYSTEM_STATUS: 'production',
        DEBUG: '0',
        LOOM73_THEME: 'plain',
        DBTYPE: 'mysql',
        DBHOST: requiredTestValue('LOOM73_TEST_DB_HOST'),
        DBPORT: requiredTestValue('LOOM73_TEST_DB_PORT'),
        DBNAME: 'loom73_test',
        DBUSER: requiredTestValue('LOOM73_TEST_DB_USER'),
        DBPASS: requiredTestValue('LOOM73_TEST_DB_PASSWORD', true),
        DB_CONNECTION: 'mysql',
        DB_CHARSET: 'utf8mb4',
        DB_TIMEZONE: '+00:00',
        YARN_STORAGE_PATH: path.join(serverRoot, 'storage'),
    };
} else if (!externalBaseURL && process.env.CI) {
    throw new Error('CI browser tests require LOOM73_TEST_INSTANCE.');
}

export default defineConfig({
    testDir: './tests/Browser',
    testMatch: '**/*.spec.mjs',
    fullyParallel: false,
    workers: 1,
    forbidOnly: Boolean(process.env.CI),
    retries: 0,
    reporter: [
        ['list'],
        ['html', { open: 'never' }],
    ],
    use: {
        baseURL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
        {
            name: 'firefox',
            use: { ...devices['Desktop Firefox'] },
        },
        {
            name: 'webkit',
            use: { ...devices['Desktop Safari'] },
        },
        ...(process.env.LOOM73_TEST_VISUAL === '1' ? [{
            name: 'visual',
            testDir: './tests/Visual',
            use: { ...devices['Desktop Chrome'] },
            snapshotPathTemplate: '{testDir}/baseline/{platform}/{arg}{ext}',
        }] : []),
    ],
    webServer: externalBaseURL ? undefined : {
        command: 'php -S 127.0.0.1:8173 -t public_html/public tests/Fixtures/Browser/router.php',
        cwd: serverRoot,
        url: baseURL + '/assets/loom73.svg',
        reuseExistingServer: false,
        timeout: 15_000,
        env: serverEnvironment,
    },
});
