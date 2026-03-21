#!/bin/sh
set -e

echo "==> VyOS UI Container Starting..."

# Create data directory if it doesn't exist
mkdir -p /data
chown www-data:www-data /data

# Database setup: PostgreSQL (preferred) or SQLite fallback
if [ "${DB_CONNECTION:-sqlite}" = "pgsql" ]; then
    echo "==> Using PostgreSQL (${DB_HOST:-localhost}:${DB_PORT:-5432}/${DB_DATABASE:-vyosui})"
    # Wait for PostgreSQL to be ready
    for i in $(seq 1 30); do
        if pg_isready -h "${DB_HOST:-localhost}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME:-vyosui}" -q 2>/dev/null; then
            echo "==> PostgreSQL is ready"
            break
        fi
        echo "==> Waiting for PostgreSQL... ($i/30)"
        sleep 2
    done
else
    # SQLite fallback (for local dev)
    if [ ! -f /data/database.sqlite ]; then
        echo "==> Creating SQLite database..."
        touch /data/database.sqlite
        chown www-data:www-data /data/database.sqlite
    fi
    ln -sf /data/database.sqlite /app/database/database.sqlite
fi

# Create ACME webroot
mkdir -p /data/acme-webroot/.well-known/acme-challenge

# SSL certificate handling
mkdir -p /data/ssl

# Check for Let's Encrypt domain
DOMAIN="${SSL_DOMAIN:-}"

if [ -n "$DOMAIN" ] && [ -f "/data/letsencrypt/live/$DOMAIN/fullchain.pem" ]; then
    # Use existing Let's Encrypt cert
    echo "==> Using existing Let's Encrypt certificate for $DOMAIN"
    ln -sf "/data/letsencrypt/live/$DOMAIN/fullchain.pem" /data/ssl/cert.pem
    ln -sf "/data/letsencrypt/live/$DOMAIN/privkey.pem" /data/ssl/key.pem
elif [ ! -f /data/ssl/cert.pem ] || [ ! -f /data/ssl/key.pem ]; then
    # Generate temporary self-signed cert (will be replaced by Let's Encrypt)
    CN="${SSL_DOMAIN:-${SSL_CN:-vyos-ui}}"
    echo "==> Generating temporary self-signed certificate for $CN..."
    openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
        -keyout /data/ssl/key.pem \
        -out /data/ssl/cert.pem \
        -subj "/CN=$CN/O=VyOS-UI/C=US" \
        -addext "subjectAltName=DNS:$CN,DNS:localhost,IP:127.0.0.1" \
        2>/dev/null
fi

# Ensure storage directories exist and are writable
mkdir -p /app/storage/framework/{sessions,views,cache/data}
mkdir -p /app/storage/logs
mkdir -p /app/bootstrap/cache
chown -R www-data:www-data /app/storage /app/bootstrap/cache

# Persist .env on data volume so APP_KEY survives container rebuilds
if [ -f /data/.env ]; then
    echo "==> Restoring .env from persistent volume..."
    cp /data/.env /app/.env
    # Update DB settings from environment (handles sqlite→pgsql migration)
    if [ -n "$DB_CONNECTION" ]; then
        sed -i "s|^DB_CONNECTION=.*|DB_CONNECTION=${DB_CONNECTION}|" /app/.env
        sed -i "s|^DB_HOST=.*|DB_HOST=${DB_HOST:-127.0.0.1}|" /app/.env
        sed -i "s|^DB_PORT=.*|DB_PORT=${DB_PORT:-5432}|" /app/.env
        sed -i "s|^DB_DATABASE=.*|DB_DATABASE=${DB_DATABASE:-vyosui}|" /app/.env
        sed -i "s|^DB_USERNAME=.*|DB_USERNAME=${DB_USERNAME:-}|" /app/.env
        sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASSWORD:-}|" /app/.env
        # Add DB lines if they don't exist yet
        grep -q "^DB_HOST=" /app/.env || echo "DB_HOST=${DB_HOST:-127.0.0.1}" >> /app/.env
        grep -q "^DB_PORT=" /app/.env || echo "DB_PORT=${DB_PORT:-5432}" >> /app/.env
        grep -q "^DB_USERNAME=" /app/.env || echo "DB_USERNAME=${DB_USERNAME:-}" >> /app/.env
        grep -q "^DB_PASSWORD=" /app/.env || echo "DB_PASSWORD=${DB_PASSWORD:-}" >> /app/.env
    fi
elif [ ! -f /app/.env ] || ! grep -q "APP_KEY=base64:" /app/.env; then
    echo "==> Creating .env from environment variables..."
    cat > /app/.env <<ENVFILE
APP_NAME="${APP_NAME:-VyOS-UI}"
APP_ENV="${APP_ENV:-production}"
APP_KEY=${APP_KEY:-}
APP_DEBUG=${APP_DEBUG:-false}
APP_URL=${APP_URL:-https://localhost}

LOG_CHANNEL=stderr
LOG_LEVEL=${LOG_LEVEL:-warning}

DB_CONNECTION=${DB_CONNECTION:-sqlite}
DB_HOST=${DB_HOST:-127.0.0.1}
DB_PORT=${DB_PORT:-5432}
DB_DATABASE=${DB_DATABASE:-/data/database.sqlite}
DB_USERNAME=${DB_USERNAME:-}
DB_PASSWORD=${DB_PASSWORD:-}

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true

QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=local

TERMINAL_WS_PORT=${TERMINAL_WS_PORT:-8090}
REGISTRATION_ENABLED=${REGISTRATION_ENABLED:-false}
ENVFILE
fi

# Generate app key if not set in .env
if ! grep -q "APP_KEY=base64:" /app/.env 2>/dev/null; then
    echo "==> Generating application key..."
    php artisan key:generate --force
fi

# Persist .env to data volume for future container rebuilds
cp /app/.env /data/.env

# Run migrations
echo "==> Running database migrations..."
php artisan migrate --force

# Cache config and routes for production
echo "==> Caching configuration..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "==> Starting services via supervisord..."

# Start supervisord in background first (nginx needs to be running for ACME)
/usr/bin/supervisord -c /etc/supervisord.conf &
SUPERVISOR_PID=$!

# Wait for nginx to be ready
sleep 3

# Request Let's Encrypt certificate if domain is set and cert doesn't exist yet
if [ -n "$DOMAIN" ] && [ ! -f "/data/letsencrypt/live/$DOMAIN/fullchain.pem" ]; then
    echo "==> Requesting Let's Encrypt certificate for $DOMAIN..."
    certbot certonly \
        --webroot \
        --webroot-path=/data/acme-webroot \
        --config-dir=/data/letsencrypt \
        --work-dir=/tmp/certbot \
        --logs-dir=/tmp/certbot-logs \
        -d "$DOMAIN" \
        --email "${SSL_EMAIL:-admin@$DOMAIN}" \
        --agree-tos \
        --no-eff-email \
        --non-interactive \
        && {
            echo "==> Certificate obtained! Linking..."
            ln -sf "/data/letsencrypt/live/$DOMAIN/fullchain.pem" /data/ssl/cert.pem
            ln -sf "/data/letsencrypt/live/$DOMAIN/privkey.pem" /data/ssl/key.pem
            echo "==> Reloading nginx with new certificate..."
            nginx -s reload
        } || {
            echo "==> Let's Encrypt failed, continuing with self-signed cert"
        }
fi

# Set up daily renewal check
(while true; do
    sleep 86400
    certbot renew \
        --config-dir=/data/letsencrypt \
        --work-dir=/tmp/certbot \
        --logs-dir=/tmp/certbot-logs \
        --quiet \
        && nginx -s reload
done) &

# Wait for supervisor
wait $SUPERVISOR_PID
