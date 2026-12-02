# ==============================================================
# Dockerfile - Smart Green Composter (ZeroWaste Green)
# Multi-Stage Build: Node 22 (Assets) + Composer 2 (Vendor) -> PHP 8.4 FPM + Nginx (Alpine, Non-Root)
# ==============================================================

# Stage 1: Build Vite + Tailwind CSS v4 assets
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js ./
COPY resources/ resources/
RUN npm run build

# Stage 2: Install production PHP dependencies
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --optimize-autoloader \
    --no-interaction \
    --no-scripts

# Stage 3: Minimal hardened production runtime (non-root on port 8080)
FROM php:8.4-fpm-alpine AS runtime

LABEL maintainer="SMKN 4 Bogor <it@smkn4bogor.sch.id>"
LABEL app="smart-green-composter"

WORKDIR /var/www/html

RUN apk update && apk upgrade --no-cache && \
    apk add --no-cache \
        nginx \
        supervisor \
        tzdata \
        curl \
        libpng \
        libjpeg-turbo \
        freetype \
        libzip \
        icu-libs \
        oniguruma \
        sqlite-libs \
        libxml2 && \
    apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        linux-headers \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        libzip-dev \
        icu-dev \
        oniguruma-dev \
        sqlite-dev \
        libxml2-dev && \
    docker-php-ext-configure gd --with-freetype --with-jpeg && \
    docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        pdo_sqlite \
        mbstring \
        bcmath \
        gd \
        zip \
        intl \
        opcache \
        pcntl && \
    apk del --no-network .build-deps && \
    rm -rf /var/cache/apk/* /tmp/pear /etc/nginx/http.d/default.conf

ENV TZ=Asia/Jakarta

# Konfigurasi PHP, PHP-FPM, Nginx, dan Supervisor (hardened & minimal footprint)
COPY deploy/docker/php.ini /usr/local/etc/php/conf.d/99-sgc.ini
COPY deploy/docker/php-fpm-www.conf /usr/local/etc/php-fpm.d/zz-sgc.conf
COPY deploy/docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY deploy/nginx/nginx-main.conf /etc/nginx/nginx.conf
COPY deploy/nginx/security-headers.conf /etc/nginx/snippets/security-headers.conf
COPY deploy/nginx/nginx.conf /etc/nginx/http.d/default.conf
COPY deploy/docker/entrypoint.sh /usr/local/bin/sgc-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/sgc-entrypoint && chmod +x /usr/local/bin/sgc-entrypoint

# Salin kode aplikasi (tanpa test/dev file) & build artifacts
COPY app/ app/
COPY bootstrap/ bootstrap/
COPY config/ config/
COPY database/ database/
COPY public/ public/
COPY resources/ resources/
COPY routes/ routes/
COPY storage/ storage/
COPY artisan composer.json composer.lock ./
COPY --from=vendor /app/vendor vendor/
COPY --from=assets /app/public/build public/build/

RUN rm -f bootstrap/cache/*.php && \
    mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache && \
    php artisan package:discover --ansi && \
    chown -R www-data:www-data /var/www/html && \
    find /var/www/html -type d -exec chmod 755 {} \; && \
    find /var/www/html -type f -exec chmod 644 {} \; && \
    chmod -R 775 storage bootstrap/cache && \
    chmod +x /usr/local/bin/sgc-entrypoint

USER www-data

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/up || exit 1

ENTRYPOINT ["/usr/local/bin/sgc-entrypoint"]

# Stage 4: Isolated test runner image (PHPUnit + dev dependencies + composer audit)
FROM runtime AS test

USER root

COPY --from=vendor /usr/bin/composer /usr/bin/composer
COPY .env.example .env
COPY phpunit.xml ./
COPY tests/ tests/

RUN composer install --prefer-dist --no-interaction --no-scripts && \
    php artisan package:discover --ansi && \
    chown -R www-data:www-data /var/www/html

USER www-data

ENTRYPOINT []
CMD ["php", "artisan", "test"]
