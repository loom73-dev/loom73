# Testing Loom73

Run commands from the repository root. Start with PHPUnit for a PHP change and Playwright for a change that affects a rendered page. Shell examples use Bash and work in Git Bash unless marked as Linux-specific.

## Run the PHP tests

Use PHP 8.3 or 8.4 with Composer and the development dependencies installed.

```bash
composer install
composer check-platform-reqs
composer test
```

`phpunit.xml.dist` defines the `unit` and `integration` suites. The bootstrap in `tests/bootstrap.php` loads Composer, core configuration and Loom73 functions. It does not load the application's local `.env`. You can run the standard PHP suite from a fresh checkout before installing a Loom73 instance.

| To run | Command |
|---|---|
| Unit tests only | `composer test -- --testsuite unit` |
| Integration tests only | `composer test -- --testsuite integration` |
| One test class | `composer test -- --filter LedgerRetentionTest` |
| The suite with readable test names | `composer test -- --testdox` |
| The suite with reasons for skipped tests | `composer test -- --display-skipped` |

The integration suite includes HTTP tests that start a temporary PHP server on the loopback interface. These can run locally without MySQL. The MySQL connection, CRUD and installation tests are skipped when `LOOM73_TEST_MYSQL` is unset.

## Test with MySQL

The Beam integration tests require a **disposable database named `loom73_test`** and a user with access to it. The CRUD tests create temporary tables. Use dedicated test credentials. Connection settings come from the process environment.

Once the database and user exist, run the Beam integration tests in a subshell. Replace the sample values with your local test credentials.

```bash
(
    export LOOM73_TEST_MYSQL=1
    export LOOM73_TEST_DB_HOST=127.0.0.1
    export LOOM73_TEST_DB_PORT=3306
    export LOOM73_TEST_DB_NAME=loom73_test
    export LOOM73_TEST_DB_USER=loom73_test
    export LOOM73_TEST_DB_PASSWORD='local-test-password'

    composer test -- tests/Integration/Beam
)
```

The subshell keeps these settings scoped to this run. An explicitly empty password is accepted if the test account uses one.

### Installation smoke test

Running the **full** PHP suite with MySQL enabled also runs `InstallationSmokeTest`. This test executes the real `php shuttle loom73.install`, creates the core schema and seeds, and writes the runtime directories. GitHub Actions prepares the following for each PHP job:

- An empty `loom73_test` database on MySQL 8.4.
- A fresh copy of the committed blueprint with Composer dependencies available, no `storage/` directory and no `config/.env`.
- `LOOM73_TEST_INSTANCE` set to that copy. Its directory name must start with `loom73-install-` and it must be a direct child of `RUNNER_TEMP` or, when unset, PHP's system temporary directory.

The test checks the schema, seeded roles and asset type, the version baseline in `core_updates`, writable storage and a `HEALTHY` result from `loom73.info`. It leaves the installed instance available to the browser tests. A repeat installation test needs a fresh copy and an empty database. The preparation commands are in the **Prepare disposable installation** step of `.github/workflows/php-tests.yml`.

## Run the browser tests

Use Node.js 24 and a working local Loom73 installation with its application database configured. The browser visits the actual public pages, so the homepage must be able to boot the application and connect to its database. See the [deployment guide](deployment.md) for instance setup.

```bash
npm ci
npx playwright install chromium firefox webkit
npm run build
npm run test:browser
```

On Linux, use `npx playwright install --with-deps chromium firefox webkit` to install the browsers and their operating system dependencies. Rebuild the frontend after changing its source so that the browser reads the updated CSS and JavaScript.

By default, Playwright starts the PHP development server at `http://127.0.0.1:8173` and serves `public_html/public`. Keep that port free. The router in `tests/Fixtures/Browser/router.php` serves static assets and forwards application routes to Loom73. Apache rewrite rules and response headers need a check on an Apache instance.

| To run | Command |
|---|---|
| All standard tests in one browser | `npm run test:browser -- --project=webkit` |
| One component in one browser | `npm run test:browser -- dialog.spec.mjs --project=chromium` |
| List the tests Playwright discovered | `npm run test:browser -- --list` |
| Open the last HTML report | `npm run test:browser:report` |

To test an already running development instance, supply its base URL. Playwright then uses that server directly. The supplied specs expect the blueprint's public routes and demo markup.

```bash
LOOM73_TEST_BASE_URL=https://example.com npm run test:browser -- --project=chromium
```

### Reuse a browser contract in a fork

The files under `tests/Browser/contracts/` define shared behavior. A `.spec.mjs` file under `tests/Browser/` selects the page and component for an instance. `tests/Fixtures/Browser/` contains server setup files.

For example, a fork with a keyboard-focusable tooltip trigger at `/help` can add `tests/Browser/help.spec.mjs`:

```js
import { defineTooltipTests } from './contracts/tooltip.mjs';

defineTooltipTests({
    name: 'Help tooltip',
    url: '/help',
    trigger: '#help-tooltip-trigger',
});
```

The selector identifies one element with a non-empty `data-tooltip` value. The contract checks pointer and keyboard interaction, Escape and the association between the trigger and the tooltip. Navigation, dialogs, dismissible messages, InView, forms and tables have their own contracts. Adapt demo-specific routes, copy and expected data in the calling specs when they change in your application.

## Read an accessibility result

`tests/Browser/accessibility.spec.mjs` scans public pages and interactive states with `@axe-core/playwright`. Each test opens the page, establishes the state it wants to inspect and calls `checkAccessibility(page)`. For example, the dialog test opens the modal and verifies that it is visible before scanning it.

```bash
npm run test:browser -- accessibility.spec.mjs --project=chromium
npm run test:browser:report
```

| Result | How to use it |
|---|---|
| Failure | A rule with a configured WCAG A or AA tag found a violation. The assertion includes the rule ID, element selector, reason and help URL. |
| Advisory | A best-practice rule found an issue. Review the `axe-review` annotation in the report. |
| Incomplete | Axe could not determine the result. Inspect the element in the reported state, for example text over a background that axe could not resolve. |

When there are findings, the test attaches `axe-results.json` with `failures`, `advisories` and `incomplete`. Passing scans cover the automated checks for the pages and states exercised. Keyboard navigation, focus order and the experience with assistive technology also need human review.

## Review a visual change

The optional `visual` project uses Chromium and the Plain theme. It captures the desktop homepage at 1280 × 800 and the expanded mobile navigation at 390 × 844. The approved Linux references live in `tests/Visual/baseline/linux/`.

To run the visual project on its own:

```bash
LOOM73_TEST_VISUAL=1 npm run test:browser -- --project=visual
```

Playwright selects the baseline directory by operating system. On Windows the path ends in `win32/`. A first run on a platform without a reference reports a missing snapshot and writes a candidate image. Use the Linux CI output when reviewing the project's official references.

1. Open the **PHP 8.4** job and download the `playwright-php-8.4` artifact.
2. Open the visual test in the report. For a changed reference, compare the expected, actual and diff images. For a missing reference, inspect the actual image.
3. If the change is unintended, fix the layout and rerun. If it is intended, copy the reviewed `home-desktop-actual.png` or `mobile-navigation-actual.png` from `test-results/` into `tests/Visual/baseline/linux/`. Drop the `-actual` suffix and commit the approved PNG.
4. The next run compares the rendered page against the committed reference.

## Continuous integration

The `PHP tests` workflow runs on branch pushes and pull requests targeting `main`. Both PHP 8.3 and PHP 8.4 jobs validate Composer configuration and platform requirements, lint PHP, run PHPUnit with MySQL enabled, and build the frontend in the disposable installation. Playwright then runs the functional and accessibility tests in Chromium, Firefox and WebKit. The PHP 8.4 job also runs the Linux visual comparisons.

Each job uploads its own `playwright-php-<version>` artifact for seven days. It contains the HTML report and test results. To view a downloaded report, extract the archive and run the following from the repository, using the path to the extracted report directory:

```bash
npx playwright show-report /path/to/extracted/playwright-report
```

For a browser failure, start with the first failed assertion and its page snapshot. Open the retained screenshot or trace to see what the browser rendered and which action preceded the failure. If startup times out locally, run `DEBUG=pw:webserver npm run test:browser` in Bash. The readiness check requests the static logo at `/assets/loom73.svg`. A successful response there confirms the server can serve an asset. The homepage test also exercises PHP routing, application startup and the database connection.
