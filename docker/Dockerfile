# syntax=docker/dockerfile:1

# Global build arg: must be declared before the first FROM to be usable in FROM.
ARG PHP_VERSION=8.5.1

###############################################
# Composer dependencies
###############################################
FROM composer:2.8.12 AS composer_deps
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-progress \
    --no-scripts \
    --optimize-autoloader

###############################################
# Frontend build (Vite)
###############################################
FROM node:22.22.0-bookworm-slim AS frontend_build
WORKDIR /app

COPY package.json package-lock.json* ./
RUN if [ -f package-lock.json ]; then npm ci --include=optional; else npm install --include=optional; fi

COPY resources ./resources
COPY public ./public
COPY vite.config.* ./
# Build production assets into public/build.
RUN npm run build

###############################################
# Runtime (PHP-FPM, non-root)
###############################################
# Pin the PHP version to the one selected on CloudLinux (8.5). No ffmpeg, no
# pcntl: the production host has neither, so the dev image must not either.
FROM php:${PHP_VERSION}-fpm-alpine AS runtime

RUN apk add --no-cache \
        bash \
        freetype \
        icu-libs \
        libjpeg-turbo \
        libpng \
        libwebp \
        libzip \
        oniguruma \
        shadow \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        freetype-dev \
        icu-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
        oniguruma-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" bcmath gd intl pdo_mysql zip \
    && apk del .build-deps

# PHP config for FPM *and* CLI (upload/memory/time limits match the host).
COPY docker/php.ini /usr/local/etc/php/conf.d/99-photobooth.ini

# The FPM pool mirrors the host's disable_functions. The CLI stays unrestricted
# so Composer and artisan can run (the host disables them for the web SAPI too).
COPY docker/php-fpm/zz-photobooth.conf /usr/local/etc/php-fpm.d/zzz-photobooth.conf

# Non-root app user (uid/gid 1000).
RUN addgroup -g 1000 app && adduser -D -u 1000 -G app app

WORKDIR /var/www/html

# Application code and built artifacts.
COPY --chown=app:app . .
COPY --chown=app:app --from=composer_deps /app/vendor ./vendor
COPY --chown=app:app --from=frontend_build /app/public/build ./public/build

# Writable runtime dirs.
RUN mkdir -p \
        storage/app/private \
        storage/framework/cache \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        /tmp \
    && chown -R app:app storage bootstrap/cache /tmp

USER app

EXPOSE 9000
CMD ["php-fpm"]
