# VyCTL REST API (v1)

VyCTL has a small read-mostly REST API for scripts, dashboards and monitoring
tools. Every endpoint returns JSON. The web UI does not use this API; it is for
external integrations.

Base URL: `https://<your-vyctl-host>/api/v1`

## Authentication

Create a token in the web UI under **Account > API tokens**
(`/account/api-tokens`). Choose:

- **Abilities**: which endpoints the token may call (see the table below).
  A token with no abilities selected gets `*` (all abilities).
- **Expiry**: never, 30, 90 or 365 days.

The token is shown once. VyCTL stores only its SHA-256 hash.

Send it as a bearer token on every request:

```
Authorization: Bearer <token>
```

## Rate limit

60 requests per minute per token (per IP address when no token is sent).
Over the limit, the API returns `429 Too Many Requests`.

## Abilities

| Ability | Grants |
|---|---|
| `nodes:read` | List nodes, node details, live node status |
| `interfaces:read` | Interface list of a node |
| `system:read` | System info, routing table, connection table of a node |
| `firewall:read` | Firewall config and statistics of a node |
| `alerts:read` | Alert history and active alerts |
| `alerts:write` | Acknowledge an alert |
| `*` | All of the above |

## Endpoints

`{node}` is the numeric node ID from `GET /nodes`.

A token sees what its owner sees in the web UI: admins see every node, other
users see only the nodes of their teams. Alerts follow their node. A node or
alert outside the token owner's teams returns `404`, the same as one that does
not exist.

| Method | Path | Ability | Returns |
|---|---|---|---|
| GET | `/nodes` | `nodes:read` | All nodes: `id`, `name`, `host`, `port`, `location`, `version`, `last_seen_at` |
| GET | `/nodes/{node}` | `nodes:read` | One node, plus `latitude` and `longitude` |
| GET | `/nodes/{node}/status` | `nodes:read` | Live status read from the router (see below) |
| GET | `/nodes/{node}/interfaces` | `interfaces:read` | Parsed interface list |
| GET | `/nodes/{node}/system` | `system:read` | Raw `version`, `uptime`, `memory` and `cpu` output |
| GET | `/nodes/{node}/routes` | `system:read` | Raw `show ip route` output |
| GET | `/nodes/{node}/connections` | `system:read` | Raw IPv4 conntrack table |
| GET | `/nodes/{node}/firewall` | `firewall:read` | Firewall `config` (JSON) and `statistics` (text) |
| GET | `/alerts` | `alerts:read` | Latest alerts, newest first. Query `limit` (default 100, max 500) |
| GET | `/alerts/active` | `alerts:read` | Unresolved alerts |
| POST | `/alerts/{id}/acknowledge` | `alerts:write` | Marks the alert acknowledged by the token's user |

Endpoints under `/nodes/{node}/...` (other than the node record itself) query
the router live over the VyOS HTTP API, with a 10 second timeout.

### Response shape

Success:

```json
{ "data": ... }
```

`GET /nodes/{node}/status` example:

```json
{
  "data": {
    "id": 1,
    "name": "edge-01",
    "host": "192.0.2.1",
    "location": "Nairobi",
    "online": true,
    "uptime": "...",
    "cpu": { "percent": 3.1, "load1": 3.1, "load5": 2.8, "load15": 2.5 },
    "memory": { "total": 3934, "used": 812, "free": 3122, "percent": 20.6 },
    "interfaces": { "total": 6, "up": 5 },
    "bgp": { "localAs": "64500", "established": 2, "total": 2 },
    "ntp": { "synced": true, "server": "198.51.100.10" },
    "version": "1.4.0",
    "error": null,
    "checked_at": "2026-12-06T10:00:00+00:00"
  }
}
```

If the router cannot be reached, `status` still returns `200` with
`"online": false` and `"error": "Router did not respond"`. The full reason is
written to the VyCTL server log, not returned to the caller.

### Errors

| Status | Body | Meaning |
|---|---|---|
| 401 | `{"error": "API token required"}` | No bearer token sent |
| 401 | `{"error": "Invalid or expired token"}` | Unknown, revoked or expired token |
| 403 | `{"error": "Token lacks required ability: <ability>"}` | Token does not have the ability for this endpoint |
| 404 | | Node or alert ID does not exist, or belongs to another team |
| 429 | | Rate limit reached |
| 502 | `{"error": "Failed to ...: router did not respond"}` | VyCTL could not read from the router (details in the server log) |

## Example

```sh
curl -s -H "Authorization: Bearer $VYCTL_TOKEN" \
  https://vyctl.example.com/api/v1/alerts/active
```

## Versioning

The API is versioned in the path (`/api/v1`). Breaking changes will go in a new
version; changes are listed in [CHANGELOG.md](../CHANGELOG.md).
