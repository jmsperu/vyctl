# =============================================================================
# Stage 1: Build frontend assets
# =============================================================================
FROM node:22-alpine AS frontend

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY vite.config.js ./
COPY resources/ resources/
COPY public/ public/

RUN npx vite build

# =============================================================================
# Stage 2: PHP application + Nginx + Node terminal server
# =============================================================================
FROM php:8.4-fpm-alpine

# Install system dependencies
RUN apk add --no-cache \
    nginx \
    nodejs \
    npm \
    supervisor \
    openssl \
    sqlite \
    sqlite-dev \
    libzip-dev \
    icu-dev \
    linux-headers \
    openssh-client \
    certbot \
    certbot-nginx \
    postgresql-dev \
    postgresql-client \
    libpng-dev \
    freetype-dev \
    libjpeg-turbo-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
        pdo_sqlite \
        pdo_pgsql \
        pcntl \
        bcmath \
        zip \
        intl \
        gd \
    && rm -rf /var/cache/apk/*

# Install composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Install PHP dependencies (composer files first for layer caching)
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# Copy application code
COPY . .

# Complete composer autoload (now that all code is present)
RUN composer dump-autoload --optimize --no-dev

# Copy built frontend from stage 1
COPY --from=frontend /app/public/build public/build

# Install Node dependencies for the terminal server (production only)
RUN cd /app && npm ci --omit=dev

# Copy Docker config files (remove default Alpine nginx config that conflicts)
RUN rm -f /etc/nginx/http.d/default.conf && \
    sed -i '/ssl_session_cache/d' /etc/nginx/nginx.conf 2>/dev/null || true
COPY docker/nginx.conf /etc/nginx/http.d/vyos-ui.conf
COPY docker/supervisord.conf /etc/supervisor.d/vyos-ui.ini
COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

# Create required directories
RUN mkdir -p /data \
    /var/log/supervisor \
    /run/nginx \
    storage/framework/sessions \
    storage/framework/views \
    storage/framework/cache \
    storage/logs \
    bootstrap/cache

# Set permissions
RUN chown -R www-data:www-data /app/storage /app/bootstrap/cache /data

# Create non-root user for runtime
RUN adduser -D -u 1001 appuser

# Expose ports: 443 (HTTPS), 80 (HTTP/ACME)
# WebSocket terminal (8090) is proxied through nginx, not exposed directly
EXPOSE 443 80

ENTRYPOINT ["/entrypoint.sh"]
