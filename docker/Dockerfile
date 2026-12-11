# syntax=docker/dockerfile:1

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
FROM php:8.5.1-fpm-alpine AS runtime

# System deps + ffmpeg for video normalization.
RUN apk add --no-cache \
        bash \
        ffmpeg \
        freetype \
        icu-libs \
        libjpeg-turbo \
        libpng \
        libzip \
        oniguruma \
        shadow \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        freetype-dev \
        icu-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libzip-dev \
        oniguruma-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd intl pdo_mysql zip \
    && docker-php-ext-configure pcntl --enable-pcntl \
    && docker-php-ext-install -j"$(nproc)" pcntl \
    && apk del .build-deps

# Production PHP config.
COPY docker/php.ini /usr/local/etc/php/conf.d/99-photobooth.ini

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
