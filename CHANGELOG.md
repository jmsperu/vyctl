# Changelog

All notable changes to VyCTL are listed here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Security

- REST API now follows team access: tokens only see and acknowledge their own teams' nodes and alerts (admins still see all). Before this, any valid token could read every node and acknowledge any alert.
- `GET /api/v1/alerts` caps `limit` at 500.
- API error responses no longer echo router exception text; details go to the server log.
- Alerting page follows team access too: users only see, acknowledge and resolve alerts for their teams' nodes, and only change rules for those nodes. Rules for all nodes (global rules) can only be created or changed by admins.
- Scheduled reboots follow team access: users can only schedule, see and cancel reboots for their own teams' nodes.
- Maintenance windows follow team access, read-only users can no longer create or delete them, and only admins can create or remove a window for all nodes (which silences alerts for everyone).
- The alerting page no longer sends notification channel settings (webhook URLs, tokens, passwords) to the browser.

### Added

- REST API reference in `docs/API.md`.
- Social preview card and `og-image.png` for link previews.
- Welcome page footer: GitHub link, Apache-2.0 note and VyOS trademark disclaimer.
- Clearer page title for search engines.
- Clone URL points at the renamed `vyctl` repository.
- Added `SECURITY.md`, `CONTRIBUTING.md` and this changelog.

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
