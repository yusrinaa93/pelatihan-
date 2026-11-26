# syntax=docker/dockerfile:1

# ---------------------------------------------------------------
# Stage 1: dependensi PHP (composer) — hanya untuk build
# ---------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# Ekstensi (gd, intl, pgsql) ada di stage runtime, jadi platform check dilewati di sini.
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist \
    --no-interaction --no-progress --ignore-platform-reqs

# ---------------------------------------------------------------
# Stage 2: build aset frontend (Vite + Tailwind) — hanya untuk build
# ---------------------------------------------------------------
FROM node:20-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
# Tailwind memindai view pagination bawaan Laravel (lihat resources/css/app.css)
COPY --from=vendor /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views \
    ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build

# ---------------------------------------------------------------
# Stage 3: runtime (tanpa Node.js, git, curl → image jauh lebih kecil)
# ---------------------------------------------------------------
FROM php:8.3-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev libjpeg-dev libfreetype6-dev libzip-dev libicu-dev libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd zip intl pdo pdo_pgsql opcache \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# upload_max_filesize: default php.ini-production hanya 2M, padahal upload tugas divalidasi sampai 10MB
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo "opcache.memory_consumption=256"; \
        echo "opcache.max_accelerated_files=20000"; \
        echo "opcache.validate_timestamps=0"; \
        echo "opcache.enable_file_override=1"; \
    } >> "$PHP_INI_DIR/conf.d/docker-php-ext-opcache.ini" \
    && { \
        echo "upload_max_filesize=12M"; \
        echo "post_max_size=16M"; \
        echo "memory_limit=256M"; \
    } > "$PHP_INI_DIR/conf.d/zz-app.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

RUN mkdir -p public/uploads storage/logs storage/framework/cache/data \
        storage/framework/sessions storage/framework/views bootstrap/cache \
    && composer dump-autoload --optimize --no-dev --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache public/uploads

# Built-in server PHP dengan beberapa worker agar request bisa diproses paralel
ENV PHP_CLI_SERVER_WORKERS=4

CMD sh -c "php artisan migrate --force && \
    php artisan optimize && \
    php artisan icons:cache && \
    php artisan filament:optimize && \
    php artisan serve --host=0.0.0.0 --port=${PORT:-8080} --no-reload"
