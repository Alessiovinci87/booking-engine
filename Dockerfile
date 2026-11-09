# syntax=docker/dockerfile:1.7
#
# Immagine dell'applicazione per lo staging dimostrativo su Railway (ADR-0021, ADR-0015).
# Un'unica immagine per due ruoli, scelti con APP_ROLE (docker/app/start.sh):
#   web   FrankenPHP che serve public/ sulla porta $PORT
#   cron  scheduler e worker delle code insieme, eseguiti a orari ogni 5 minuti e poi spenti
# Nessun segreto nell'immagine: la configurazione arriva solo da variabili d'ambiente di Railway.

# --- Frontend (Vite, Node 22) -------------------------------------------------------------------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build

# --- Applicazione (PHP 8.4) ---------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.4-bookworm AS app

RUN install-php-extensions pdo_pgsql redis gd exif intl bcmath zip pcntl opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/app/php.ini "$PHP_INI_DIR/conf.d/zz-booking-engine.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1

# Dipendenze prima del codice, per riusare la cache dei layer.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
COPY --from=assets /app/public/build public/build
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative --no-interaction \
    && chmod +x docker/app/start.sh \
    && mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache /config/caddy /data/caddy

USER www-data
ENV APP_ROLE=web

CMD ["/app/docker/app/start.sh"]
