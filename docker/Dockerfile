# syntax=docker/dockerfile:1.7
#
# Image VaniShop cho staging và dev (production chạy VPS thường — ADR-018, docs/18-operations/production.md §13).
# Một container giống một web node (ADR-052): Nginx + PHP-FPM + queue:work + scheduler dưới supervisord.
#   staging: mã + vendor (--no-dev) + asset Vite build sẵn trong image.
#   dev:     chỉ môi trường chạy; mã nguồn bind-mount từ máy (compose.dev.yaml).

ARG PHP_VERSION=8.4
ARG NODE_VERSION=24.22.3

FROM php:${PHP_VERSION}-fpm-bookworm AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql redis intl bcmath zip exif gd opcache pcntl \
    && apt-get update \
    && apt-get install -y --no-install-recommends nginx supervisor libncurses6 unzip \
    && rm -rf /var/lib/apt/lists/* /etc/nginx/sites-enabled/default \
    && mkdir -p /run/php-fpm \
    && chown www-data:www-data /run/php-fpm

COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-vanishop.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-vanishop.conf
COPY docker/nginx.conf /etc/nginx/conf.d/vanishop.conf
COPY docker/supervisord.conf /etc/supervisor/vanishop.conf
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/vanishop-entrypoint
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
# Client MySQL cùng phiên bản server (production.md §9): client MariaDB của Debian dump cả giá trị cột sinh tự động
# (customers.phone_active) nên vani:backup:drill nạp lại thất bại.
COPY --from=mysql:8.4 /usr/bin/mysql /usr/bin/mysqldump /usr/local/bin/

ENV QUEUE_WORKERS=2 \
    HORIZON_AUTOSTART=false \
    PHP_FPM_PROCESS_MANAGER=dynamic \
    PHP_FPM_MAX_CHILDREN=20 \
    PHP_OPCACHE_VALIDATE=0

WORKDIR /var/www/html
EXPOSE 80
ENTRYPOINT ["vanishop-entrypoint"]
CMD ["supervisord", "-n", "-c", "/etc/supervisor/vanishop.conf"]

FROM base AS dev

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs

FROM node:${NODE_VERSION}-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY . .
RUN npm run build

FROM base AS staging
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
RUN composer dump-autoload --no-dev --optimize --no-scripts \
    && su www-data -s /bin/sh -c "php artisan package:discover --ansi"
