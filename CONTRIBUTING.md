# Contributing to VyCTL

Thank you for helping. Bug reports, fixes, documentation and new features are all welcome. By taking part
you agree to follow our [Code of Conduct](CODE_OF_CONDUCT.md).

## Reporting a bug

Open a [GitHub issue](https://github.com/jmsperu/vyctl/issues) with:

- the VyCTL version or commit, and your VyOS version,
- what you did, what you expected, and what happened instead,
- any error from the browser console or `storage/logs/laravel.log` (remove passwords, keys and IP addresses).

We aim to reply to new issues within 7 days.

**Security problems must not go in public issues.** Follow [SECURITY.md](SECURITY.md) instead
(email cert@cert.ke and info@xcobean.co.ke, or use GitHub private vulnerability reporting).

## Suggesting a feature

Open an issue describing the problem you want solved before writing code, so we can agree the approach.
Questions and ideas can also go in [GitHub Discussions](https://github.com/jmsperu/vyctl/discussions).

## Setting up

You need PHP 8.2 or newer (8.4 recommended) with the `pdo_sqlite` extension, Composer 2 and Node.js 20 or
newer.

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
composer dev   # serves app + queue + vite
```

## Sending a change

1. Fork the repository and create a branch from `main`.
2. Keep each pull request to one change.
3. Add or update tests for what you change (see the test policy below).
4. Run all the checks below before you push. Our CI runs the same checks on every change to `main`.
5. Open a pull request against `main` explaining what changed and why, and link the issue it fixes.

A maintainer reviews every pull request before it is merged. We may ask for changes.

By sending a pull request you agree that your contribution is licensed under the
[Apache License 2.0](LICENSE), the same licence as the project.

## Checks to run

```bash
composer audit                 # known vulnerabilities in PHP dependencies
npm audit --audit-level=moderate
./vendor/bin/pint --test --dirty   # PHP style on the files you changed
./vendor/bin/phpstan analyse   # PHP static analysis
npm run lint                   # ESLint for JavaScript and Vue
php artisan test               # PHP unit and feature tests (PHPUnit)
npm test                       # JavaScript unit tests (node:test)
npm run build                  # production front-end build
```

All of these must pass. Linter warnings do not fail the build, but please do not add new ones.

## Test policy

- **Every new feature and every bug fix must come with tests** that would fail without the change. A pull
  request without tests will only be merged if a maintainer agrees tests are not practical (for example a
  pure styling change), and the pull request must say why.
- PHP tests live in `tests/Feature` (HTTP and database behaviour) and `tests/Unit`. They use PHPUnit and an
  in-memory SQLite database, so no router or external service is needed. Use the demo VyOS client or a
  mock for router calls, never a real router.
- JavaScript tests live in `tests/js` and use Node's built-in test runner (`node:test`). Put logic that is
  worth testing in plain modules under `resources/js/utils` so it can be tested without a browser.
- Access-control changes (teams, roles, API token abilities) need a test for both the allowed and the
  refused case.

## Coding standards

- **PHP**: PSR-12 as enforced by [Laravel Pint](https://laravel.com/docs/pint) (default Laravel preset).
  New and changed files must pass `./vendor/bin/pint --test`. Static analysis uses
  [Larastan](https://github.com/larastan/larastan) (`phpstan.neon`); new code must not add findings.
- **JavaScript and Vue**: ESLint with the recommended rules and `eslint-plugin-vue` essential rules
  (`eslint.config.js`). Follow the style of the surrounding components (Composition API,
  `<script setup>`, 4-space indent as in `.editorconfig`).
- **Security**: validate all input with Laravel validation, authorise every action against the user's
  teams and role, never log or return secrets, keep router credentials encrypted, and use parameterised
  queries (Eloquent or the query builder) only.
- Use documentation IP ranges (192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24, 2001:db8::/32) and
  documentation AS numbers (64496-64511) in examples and tests.
- Write clear commit messages: a short summary line, then what and why.

## Releases

Versions follow [Semantic Versioning](https://semver.org/). Each release gets a `vX.Y.Z` git tag, a GitHub
release and an entry in [CHANGELOG.md](CHANGELOG.md). Add a line under `[Unreleased]` in the changelog
for any user-visible change.
