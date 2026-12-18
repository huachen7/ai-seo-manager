FROM node:22-bookworm-slim AS frontend
WORKDIR /front
COPY frontend/package.json frontend/package-lock.json* ./
RUN npm install
COPY frontend/ ./
RUN npm run build

FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-redis --ignore-platform-req=ext-intl
COPY backend/ ./
RUN composer dump-autoload --optimize --no-dev
RUN php artisan package:discover --ansi || true

FROM php:8.3-fpm-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx curl ca-certificates libzip-dev libicu-dev unzip \
    && docker-php-ext-install pdo_mysql bcmath intl opcache pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=frontend /backend/public/index.html /var/www/html/public/index.html
COPY --from=frontend /backend/public/assets /var/www/html/public/assets
COPY fixtures /var/www/html/fixtures
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
RUN rm -f /etc/nginx/sites-enabled/default
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/www.conf
COPY docker/entrypoint-app.sh /entrypoint-app.sh
COPY docker/entrypoint-queue.sh /entrypoint-queue.sh
COPY docker/entrypoint-scheduler.sh /entrypoint-scheduler.sh
RUN chmod +x /entrypoint-app.sh /entrypoint-queue.sh /entrypoint-scheduler.sh \
    && mkdir -p storage bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 80
CMD ["/entrypoint-app.sh"]
