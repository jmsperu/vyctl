# Deploying VyOS UI as a Container on VyOS

## Build the Image

```bash
docker build -t vyos-ui:latest .
```

## Quick Test (Docker Compose)

```bash
# Generate an app key first
APP_KEY=$(docker run --rm vyos-ui:latest php artisan key:generate --show)

# Run with docker compose
APP_KEY="$APP_KEY" docker compose up -d
```

Access at http://localhost:8443 (web UI) and ws://localhost:8090 (terminal WebSocket).

## Deploy on VyOS (Container System)

VyOS 1.4+ supports OCI containers natively via `podman`.

### 1. Load the image on the VyOS router

Either build on the router or transfer the image:

```bash
# On build machine
docker save vyos-ui:latest | gzip > vyos-ui.tar.gz

# On VyOS router
sudo podman load -i /tmp/vyos-ui.tar.gz
```

### 2. Configure via VyOS CLI

```vyos
set container name vyos-ui image vyos-ui:latest
set container name vyos-ui port http source 8443 destination 8443
set container name vyos-ui port ws source 8090 destination 8090
set container name vyos-ui volume data source /config/vyos-ui destination /data
set container name vyos-ui environment APP_KEY value 'base64:YOUR_GENERATED_KEY_HERE'
set container name vyos-ui environment APP_URL value 'https://YOUR_ROUTER_IP:8443'
set container name vyos-ui environment TERMINAL_WS_PORT value '8090'
commit
save
```

### 3. Verify

```bash
show container
show container log vyos-ui
```

## Persistent Data

The SQLite database is stored at `/data/database.sqlite` inside the container.
On VyOS, this maps to `/config/vyos-ui/database.sqlite`, which survives upgrades
since `/config` is persistent.

## Environment Variables

| Variable           | Default               | Description                    |
|--------------------|-----------------------|--------------------------------|
| APP_KEY            | (auto-generated)      | Laravel encryption key         |
| APP_ENV            | production            | Application environment        |
| APP_DEBUG          | false                 | Enable debug mode              |
| APP_URL            | http://localhost:8443 | Application URL                |
| TERMINAL_WS_PORT   | 8090                  | WebSocket port for terminal    |
| LOG_LEVEL          | warning               | Log verbosity                  |
