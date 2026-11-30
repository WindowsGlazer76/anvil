# Anvil images (ADR-003, ADR-019). Build context is the project root.
#   dev   local development, code is mounted (compose.yaml)
#   prod  code, dependencies and compiled assets are part of the image (compose.prod.yaml)
#   web   NGINX with the public files of exactly this build

# ---------- Runtime shared by all stages ----------
FROM php:8.4-fpm-alpine AS base

# Erweiterungen für Symfony + Doctrine/PostgreSQL + Übersetzungen,
# dazu pg_dump/pg_restore 17, age und rclone für die Backups (ADR-012, ADR-020) und
# su-exec für die Cron-Jobs (ADR-015)
RUN apk add --no-cache icu-dev libzip-dev postgresql-dev postgresql17-client su-exec age rclone \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql opcache zip

# UTC als Server-Zeitzone (ADR-004: Speicherung in UTC)
RUN echo "date.timezone=UTC" > /usr/local/etc/php/conf.d/timezone.ini

# Photo uploads (ADR-018): 3 photos of 10 MB each plus the form fields.
RUN printf 'upload_max_filesize=10M\npost_max_size=32M\n' > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html

# ---------- Local development ----------
FROM base AS dev

RUN apk add --no-cache git unzip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# ---------- Build of the production code ----------
FROM dev AS build

ENV APP_ENV=prod APP_DEBUG=0 COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && php bin/console asset-map:compile \
    && php bin/console cache:warmup

# ---------- Production: PHP-FPM and cron ----------
FROM base AS prod

ENV APP_ENV=prod APP_DEBUG=0
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/prod.ini /usr/local/etc/php/conf.d/zz-anvil.ini
COPY docker/php/prod-fpm.conf /usr/local/etc/php-fpm.d/zz-anvil.conf
COPY docker/cron /etc/anvil
COPY --from=build /var/www/html /var/www/html
# The code belongs to root, only var/ is writable for PHP and the jobs (www-data).
RUN rm -rf docker \
    && mkdir -p var/uploads/requests var/backups var/share var/log \
    && chown -R www-data:www-data var \
    && chmod 700 var/uploads var/uploads/requests var/backups

# ---------- Production: NGINX ----------
FROM nginx:stable-alpine AS web

RUN apk add --no-cache openssl && rm -f /etc/nginx/conf.d/default.conf
# Only ANVIL_* may be replaced in the template, NGINX' own $variables stay.
ENV NGINX_ENVSUBST_FILTER=^ANVIL_
COPY docker/web/anvil.conf.template /etc/nginx/templates/anvil.conf.template
COPY docker/web/fastcgi.conf /etc/nginx/anvil-fastcgi.conf
COPY --chmod=755 docker/web/15-anvil.sh /docker-entrypoint.d/15-anvil.sh
COPY --from=build /var/www/html/public /var/www/html/public
