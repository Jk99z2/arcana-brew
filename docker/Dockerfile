FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev libonig-dev libicu-dev \
    && docker-php-ext-install zip mbstring bcmath intl pdo_mysql \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

# 1) Fresh Laravel skeleton + Filament admin panel (cached until these layers change)
WORKDIR /var/www
RUN composer create-project laravel/laravel app "^13.0" --prefer-dist --no-interaction --no-ansi

WORKDIR /var/www/app
RUN composer require "filament/filament:^5.0" --no-interaction --no-ansi

# GD (WebP/JPEG/PNG) + EXIF: admin photo uploads are resized and converted to WebP (App\Support\ImageOptimizer).
# Own layer so adding it didn't invalidate the cached composer layers above.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install gd exif \
    && rm -rf /var/lib/apt/lists/*

# 2) Apache serves the Laravel /public folder
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf

# 3) Arcana Brew overlay on top of the skeleton
COPY app/ app/
COPY bootstrap/providers.php bootstrap/providers.php
COPY config/cafe.php config/cafe.php
COPY config/changelog.php config/changelog.php
COPY database/migrations/ database/migrations/
COPY lang/ lang/
COPY routes/web.php routes/web.php
COPY resources/ resources/
COPY public/img/ public/img/

# 4) Admin uploads: allow phone-sized photos, serve storage/app/public at /storage,
#    and publish Filament's prebuilt CSS/JS (no Node build)
RUN printf "upload_max_filesize=10M\npost_max_size=64M\nmemory_limit=512M\n" > /usr/local/etc/php/conf.d/uploads.ini \
    && php artisan storage:link \
    && php artisan filament:assets

RUN chown -R www-data:www-data storage bootstrap/cache

# 5) Run migrations on start, then Apache
COPY docker/entrypoint.sh /usr/local/bin/cafe-entrypoint
RUN chmod +x /usr/local/bin/cafe-entrypoint
CMD ["cafe-entrypoint"]

EXPOSE 80
