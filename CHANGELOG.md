# Changelog

All notable changes to VyCTL are listed here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Security

- Updated PHP and JavaScript dependencies to versions with no known vulnerabilities (`composer audit` and
  `npm audit` are clean), including laravel/framework 12.78, phpseclib 3.0.60, guzzlehttp/guzzle 7.19,
  league/commonmark 2.11, symfony 7.4.27, vite, axios and ws. None of these advisories had been reported
  against VyCTL itself.
- Security reports now go to cert@cert.ke and info@xcobean.co.ke, or through GitHub private vulnerability
  reporting. `SECURITY.md` sets response and fix targets.
- REST API now follows team access: tokens only see and acknowledge their own teams' nodes and alerts (admins still see all). Before this, any valid token could read every node and acknowledge any alert.
- `GET /api/v1/alerts` caps `limit` at 500.
- API error responses no longer echo router exception text; details go to the server log.
- Alerting page follows team access too: users only see, acknowledge and resolve alerts for their teams' nodes, and only change rules for those nodes. Rules for all nodes (global rules) can only be created or changed by admins.
- Scheduled reboots follow team access: users can only schedule, see and cancel reboots for their own teams' nodes.
- Maintenance windows follow team access, read-only users can no longer create or delete them, and only admins can create or remove a window for all nodes (which silences alerts for everyone).
- The alerting page no longer sends notification channel settings (webhook URLs, tokens, passwords) to the browser.

### Added

- Continuous integration on self-hosted runners: PHP and JavaScript tests, Larastan (PHPStan), ESLint, Pint on
  changed files, `composer audit`, `npm audit` and the production build.
- Dependabot configuration for Composer, npm and GitHub Actions updates.
- JavaScript unit tests (`npm test`) and an ESLint configuration (`npm run lint`).
- `CODE_OF_CONDUCT.md` (Contributor Covenant 2.1), and a test policy and coding standards in
  `CONTRIBUTING.md`.
- REST API reference in `docs/API.md`.
- Social preview card and `og-image.png` for link previews.
- Welcome page footer: GitHub link, Apache-2.0 note and VyOS trademark disclaimer.
- Clearer page title for search engines.
- Clone URL points at the renamed `vyctl` repository.
- Added `SECURITY.md`, `CONTRIBUTING.md` and this changelog.

### Fixed

- LLDP and WAN load balancing pages: removed always-true conditions when reading the current settings
  (same result, clearer code).

## [1.0.0] - 2026-07-02

First open-source release, under the Apache License 2.0.

- Web UI for VyOS routers: firewall, NAT, static routing, BGP, OSPF, services, VPN, PKI, high availability
  and configuration management.
- Teams and multi-tenancy, with per-team access to routers.
- Read-only demo mode with a demo user and a simulated VyOS client.
- Config-driven ntopng integration.
- Router credentials encrypted at rest, API tokens with granular abilities, rate limiting, CSP in the nginx
  config.
- Docker and deploy-script install; examples use documentation IP ranges.

[Unreleased]: https://github.com/jmsperu/vyctl/compare/v1.0.0...main
[1.0.0]: https://github.com/jmsperu/vyctl/releases/tag/v1.0.0
