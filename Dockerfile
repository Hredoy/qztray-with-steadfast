FROM composer:2 AS composer_deps

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --optimize-autoloader \
    --no-scripts

FROM node:22-bookworm-slim AS node_runtime

FROM php:8.4-apache

WORKDIR /var/www/html

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        cron \
        cups-client \
        default-mysql-client \
        git \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libxml2-dev \
        libzip-dev \
        unzip \
        zip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd intl pdo_mysql zip \
    && a2enmod rewrite \
    && sed -ri "s!/var/www/html!${APACHE_DOCUMENT_ROOT}!g" /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && rm -rf /var/lib/apt/lists/*

COPY --from=node_runtime /usr/local/ /usr/local/
# The inbox sends documents up to 16 MB; PHP allows 2 MB unless told.
RUN printf 'upload_max_filesize=55M\npost_max_size=100M\n' > /usr/local/etc/php/conf.d/uploads.ini
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY . .
COPY --from=composer_deps /app/vendor ./vendor
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint
COPY docker/laravel-scheduler.cron /etc/cron.d/laravel-scheduler
# Uploaded product photos and banners live on the storage volume.
RUN rm -rf public/storage && ln -s ../storage/app/public public/storage

RUN cp .env.example .env \
    && npm ci \
    && php artisan package:discover --ansi \
    && npm run build \
    && rm -rf node_modules \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R ug+rwx storage bootstrap/cache \
    && chmod +x /usr/local/bin/app-entrypoint \
    && chmod 0644 /etc/cron.d/laravel-scheduler \
    && crontab -u www-data /etc/cron.d/laravel-scheduler

ENTRYPOINT ["app-entrypoint"]
CMD ["apache2-foreground"]
