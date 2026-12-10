# syntax=docker/dockerfile:1
FROM dunglas/frankenphp:1-php8.4 AS base

WORKDIR /app

RUN install-php-extensions pdo_pgsql intl opcache zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV SERVER_NAME=:8080 \
    COMPOSER_ALLOW_SUPERUSER=1

EXPOSE 8080

# --- dev : le code est monte en volume (voir compose.yaml) ---
FROM base AS dev

# APP_ENV non fixe ici : api/.env donne "dev" et phpunit force "test".

# Dependances pre-installees : le volume nomme api_vendor est initialise depuis l'image.
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-interaction --no-scripts

CMD ["sh", "-c", "composer install --no-interaction && exec frankenphp run --config /etc/caddy/Caddyfile --adapter caddyfile"]

# --- prod : image autonome ---
FROM base AS prod

ENV APP_ENV=prod

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && APP_SECRET=build-time-placeholder php bin/console cache:warmup --env=prod

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]
