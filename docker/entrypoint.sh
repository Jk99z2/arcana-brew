#!/bin/sh
set -e

# `docker compose exec app php artisan ...` runs as root and can leave root-owned
# files in storage/ (including the uploads volume) that Apache (www-data) can't write.
chown -R www-data:www-data storage bootstrap/cache

# MySQL is up (compose waits for its healthcheck); apply any pending migrations.
# Run as www-data so nothing it writes ends up owned by root.
su -s /bin/sh www-data -c 'php artisan migrate --force --no-interaction'

exec apache2-foreground
