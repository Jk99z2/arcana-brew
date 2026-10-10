#!/bin/sh
set -e

# MySQL is up (compose waits for its healthcheck); apply any pending migrations.
php artisan migrate --force --no-interaction

exec apache2-foreground
