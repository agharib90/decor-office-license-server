# syntax=docker/dockerfile:1.7

FROM node:22-alpine AS assets

WORKDIR /app

COPY package*.json ./
RUN npm ci

COPY . .
RUN npm run build


FROM composer:2 AS vendor

WORKDIR /app

COPY . .
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --optimize-autoloader

FROM composer:2 AS vendor-development

WORKDIR /app

COPY . .
RUN composer install \
    --prefer-dist \
    --no-interaction \
    --no-progress


FROM php:8.4-fpm-bookworm AS runtime
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        curl \
        default-mysql-client \
        git \
        gosu \
        libcurl4-openssl-dev \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libsqlite3-dev \
        libsodium-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        curl \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_mysql \
        pdo_sqlite \
        sodium \
        zip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY docker/php/local.ini \
    /usr/local/etc/php/conf.d/99-license-server.ini
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build
COPY docker/php/entrypoint.sh \
    /usr/local/bin/license-server-entrypoint

RUN chmod +x /usr/local/bin/license-server-entrypoint \
    && mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data \
        storage \
        bootstrap/cache

ENTRYPOINT ["license-server-entrypoint"]
CMD ["php-fpm", "-F"]


FROM runtime AS development

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=vendor-development /app/vendor ./vendor


FROM runtime AS production

COPY docker/php/production.ini \
    /usr/local/etc/php/conf.d/99-license-server-production.ini
COPY docker/production/secret-entrypoint.sh \
    /usr/local/bin/license-server-production-entrypoint

RUN chmod 0555 /usr/local/bin/license-server-production-entrypoint \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
ENTRYPOINT ["license-server-production-entrypoint"]
CMD ["php-fpm", "-F"]


FROM nginx:1.27-alpine AS web

COPY docker/nginx/default.conf \
    /etc/nginx/conf.d/default.conf
COPY --from=runtime /var/www/html/public \
    /var/www/html/public


FROM nginxinc/nginx-unprivileged:1.27-alpine AS production-web

COPY docker/nginx/production.conf \
    /etc/nginx/conf.d/default.conf
COPY --from=production /var/www/html/public \
    /var/www/html/public

USER 101