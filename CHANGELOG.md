# Changelog

## 6.4.0 — 2026-12-21

### Added

- `composer test` runs the PHPUnit unit and integration suites. CI tests against PHP 8.3 and 8.4 with MySQL 8.4.
- An installation smoke test runs `loom73.install` against an empty database, verifies the schema, seed data, version baseline and storage directories, then checks that `loom73.info` reports `HEALTHY`.
- Playwright tests cover public routes and frontend interactions in Chromium, Firefox and WebKit. Forks can reuse the component tests with their own pages and selectors.
- Automated accessibility checks cover public pages and interactive states. Two visual checks compare the Plain desktop homepage and expanded mobile navigation with approved Linux screenshots.
- The [testing guide](documentation/testing.md) explains how to run the suites, inspect failures and review visual changes.

### Fixed

- Beam rejects SQL identifiers containing a trailing newline.
- Ledger respects `ledger.retention = 0` and skips retention cleanup. Invalid retention values raise an exception.
- Shuttle resolves commands through a registry of discovered command files and rejects unknown names.
- Closing a native dialog returns focus to its opening button after pointer activation in WebKit. The Components demo dialog now takes its accessible name from its heading.
- Plain improves text contrast on the accent background used by form buttons on hover and focus.

### Changed

- The VPS deployment excludes the test suites, fixtures, visual baselines and test runner configuration.

### Compatibility

- Upgrading from 6.3.0 requires no database schema changes.
- Applications with custom Shuttle commands should use filenames such as `project.sync.php`. Each dot-separated segment must start with a letter or underscore and may also contain digits after the first character.

## 6.3.0 — 2026-10-11

### Added

- `loom73.update` plans and applies ordered core database updates, records successful scripts, and stops on failure.
- Existing 6.2.0 databases can register a baseline after core schema verification.
- Applications can override core configuration through `application/config/modules/` and explicitly map controller routes.

### Changed

- Upgradeable core controllers and the User model now live under `lib/`.
- Application controllers take precedence over core routes; views remain under `application/views/`.

### Compatibility

- Version 6.3.0 includes no new database schema scripts. Existing 6.2.0 instances should run `php shuttle loom73.update --plan` before applying the baseline.
- Forks that directly reference a moved core controller class must update its namespace. Route URLs remain unchanged.
- Updating application code still requires a reviewed Git merge; `loom73.update` handles database changes only.
