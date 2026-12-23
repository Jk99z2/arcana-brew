FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev libonig-dev libicu-dev \
    && docker-php-ext-install zip mbstring bcmath intl pdo_mysql \
    && a2enmod rewrite headers \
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

# QR codes for the tarjeta de lealtad (App\Support\QrImage: the customer's QR and the /tarjeta
# QR for the counter). Pure PHP, draws PNGs with GD. Own layer, added in 1.15.0.
RUN composer require "chillerlan/php-qrcode:^5.0" --no-interaction --no-ansi

# Laravel Dusk for the browser tests (tests/Browser, phpunit.dusk.xml). Dev-only package; the
# browser itself runs in the selenium service of the "dusk" compose profile, not in this image.
# Auto-discovery is OFF: DuskServiceProvider registers /_dusk/login/{id} (log in as anyone) in
# every non-production environment. bootstrap/providers.php only loads it when APP_ENV=dusk.
RUN composer require --dev "laravel/dusk:^8.7" --no-interaction --no-ansi \
    && composer config extra.laravel.dont-discover --json '["laravel/dusk"]' \
    && composer dump-autoload --no-interaction --no-ansi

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
COPY public/assets/ public/assets/
COPY public/favicon.ico public/favicon.ico

# 4) Admin uploads: allow phone-sized photos, serve storage/app/public at /storage,
#    and publish Filament's prebuilt CSS/JS (no Node build). The skeleton's static robots.txt
#    is removed: Laravel generates it (App\Http\Controllers\SeoController).
RUN printf "upload_max_filesize=10M\npost_max_size=64M\nmemory_limit=512M\n" > /usr/local/etc/php/conf.d/uploads.ini \
    && php artisan storage:link \
    && rm -f public/robots.txt \
    && php artisan filament:assets

RUN chown -R www-data:www-data storage bootstrap/cache

# 5) Run migrations on start, then Apache
COPY docker/entrypoint.sh /usr/local/bin/cafe-entrypoint
RUN chmod +x /usr/local/bin/cafe-entrypoint
CMD ["cafe-entrypoint"]

EXPOSE 80
