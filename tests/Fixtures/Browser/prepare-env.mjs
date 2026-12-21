import { writeFileSync } from 'node:fs';
import path from 'node:path';
import config from '../../../playwright.config.mjs';

const server = config.webServer;

if (
    process.env.LOOM73_TEST_MYSQL !== '1' ||
    !process.env.LOOM73_TEST_INSTANCE ||
    !server?.cwd ||
    server.env?.DBNAME !== 'loom73_test'
) {
    throw new Error(
        'Browser environment preparation requires a disposable test instance.'
    );
}

/**
 * Persist the validated CI values for PHP's normal .env bootstrap.
 * Escaped dollar signs remain literal when phpdotenv loads the file.
 */
const contents = Object.entries(server.env)
    .map(([key, value]) => `${key}=${JSON.stringify(value).replace(/\$/g, '\\$')}`)
    .join('\n') + '\n';

writeFileSync(
    path.join(server.cwd, 'config', '.env'),
    contents,
    { mode: 0o600 }
);

console.log('[browser] Prepared .env for the disposable test instance.');