FROM php:8.4-fpm-alpine

# Erweiterungen für Symfony + Doctrine/PostgreSQL + Übersetzungen,
# dazu pg_dump/pg_restore 17 für die Backups im cron-Container (ADR-012)
RUN apk add --no-cache icu-dev libzip-dev postgresql-dev postgresql17-client git unzip \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql opcache zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# UTC als Server-Zeitzone (ADR-004: Speicherung in UTC)
RUN echo "date.timezone=UTC" > /usr/local/etc/php/conf.d/timezone.ini

# Photo uploads (ADR-018): 3 photos of 10 MB each plus the form fields.
RUN printf 'upload_max_filesize=10M\npost_max_size=32M\n' > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html
