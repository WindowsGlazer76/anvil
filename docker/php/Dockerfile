FROM php:8.4-fpm-alpine

# Erweiterungen für Symfony + Doctrine/PostgreSQL + Übersetzungen
RUN apk add --no-cache icu-dev libzip-dev postgresql-dev git unzip \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql opcache zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# UTC als Server-Zeitzone (ADR-004: Speicherung in UTC)
RUN echo "date.timezone=UTC" > /usr/local/etc/php/conf.d/timezone.ini

WORKDIR /var/www/html
