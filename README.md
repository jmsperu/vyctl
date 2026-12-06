# VyCTL

[![License](https://img.shields.io/badge/license-Apache--2.0-blue.svg)](LICENSE)
[![VyOS](https://img.shields.io/badge/VyOS-1.4%2B-orange.svg)](https://vyos.io)
[![Live demo](https://img.shields.io/badge/demo-vyctl.com-2563eb.svg)](https://vyctl.com)

**A full-featured web UI and NOC for [VyOS](https://vyos.io) routers.**

VyCTL talks to your routers over the native VyOS HTTP API. No agents, no config
templating layer, no database of record fighting your routers: the router's
running config is the source of truth, VyCTL is the cockpit.

Born from a real migration: replacing end-of-life Sophos XG firewalls with VyOS
on the same hardware, and needing a UI the whole team could operate.

Live demo: <https://vyctl.com> (demo credentials on the welcome page).

## Features

**Configure**
- Interfaces (ethernet, VLANs, bridges, tunnels), DHCP, DNS, NTP, SSH and system services
- Firewall rule management, groups, NAT (source/destination), policy routing
- Static routing, BGP and OSPF (neighbors, route tables, live protocol state)
- VPN (IPsec, WireGuard), PKI/certificate management
- High availability (VRRP), config snapshots, diff, rollback and change requests
- Bulk operations across nodes, web filtering, IPAM

**Observe**
- Dashboard and customizable NOC wallboard (15+ widgets), network weathermap
- Live interface counters, WAN link timeline and outage monitoring
- Connection table, DPI application visibility (optional ntopng integration)
- Logs, audit trail of every change, reports

**Operate**
- Multi-node, multi-team with role-based access (owner / admin / operator / read-only)
- Web terminal, diagnostic tools (ping, traceroute, packet capture)
- Alerting with 13 notification channels (email, webhooks, chat, web push)
- Public read-only demo mode, feedback module, REST API with granular token abilities

## Stack

Laravel 12 · Inertia.js v2 · Vue 3 · Tailwind CSS v4 · PostgreSQL (SQLite works for small setups)

## Quick start (Docker Compose)

```bash
git clone https://github.com/jmsperu/vyctl.git vyctl && cd vyctl
cp .env.example .env        # set APP_KEY (php artisan key:generate --show), DB_PASSWORD
docker compose up -d --build
```

The app listens on 80/443. First visit walks you through creating the admin
account and adding your first node.

### Enable the API on your VyOS router

```text
set service https api keys id vyctl key 'YOUR-LONG-RANDOM-KEY'
set service https listen-address 0.0.0.0
commit; save
```

Then add the node in VyCTL with `https://<router-ip>` and that key. Use a
dedicated key per node and restrict the listen address / firewall to the
VyCTL host where possible.

## Local development

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
composer dev   # serves app + queue + vite
```

## REST API

VyCTL has a token-authenticated REST API for scripts and monitoring tools. See [docs/API.md](docs/API.md).

## Security notes

- Router credentials are stored encrypted at rest.
- API tokens carry granular abilities (`nodes:read`, `alerts:write`, ...) enforced by middleware.
- Rate limiting on webhooks, setup and public endpoints; CSP shipped in the nginx config.
- Found a vulnerability? Please email security@xcobean.com rather than opening a public issue.

## License

[Apache License 2.0](LICENSE) - Copyright (c) 2026 James Peru, Xcobean Systems Ltd.

VyOS is a registered trademark of VyOS Inc. This project is not affiliated
with or endorsed by VyOS Inc.
