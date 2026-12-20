#!/bin/sh
# Restores a backup made by backup.sh: replaces the whole database and the uploads.
# A safety backup of the current state is taken first, so a restore can be undone.
#
# Usage (from the project folder):
#   docker compose stop app
#   docker compose exec backup sh /scripts/restore.sh /backups/arcana-....tar.gz --yes
#   docker compose start app
set -eu

archive=${1:-}
confirm=${2:-}

if [ -z "$archive" ] || [ ! -f "$archive" ]; then
    echo "Usage: restore.sh /backups/arcana-<date>.tar.gz --yes" >&2
    echo "Available backups:" >&2
    ls -1t /backups/arcana-*.tar.gz 2>/dev/null | sed 's/^/  /' >&2 || echo "  (none)" >&2
    exit 1
fi

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

tar xzf "$archive" -C "$work"
if [ ! -s "$work/database.sql" ] || [ ! -d "$work/uploads" ]; then
    echo "[restore] $archive is not a valid backup (missing database.sql or uploads/)" >&2
    exit 1
fi

echo "[restore] Backup contents:"
sed 's/^/  /' "$work/info.txt" 2>/dev/null || true

if [ "$confirm" != "--yes" ]; then
    echo
    echo "This REPLACES the current database and uploaded photos with this backup."
    echo "Stop the app first (docker compose stop app), then run again with --yes."
    exit 1
fi

echo "[restore] Safety backup of the current state first..."
sh /scripts/backup.sh pre-restore

umask 077
printf '[client]\nhost=db\nuser=%s\npassword=%s\n' "$MYSQL_USER" "$MYSQL_PASSWORD" > "$work/my.cnf"
umask 022

echo "[restore] Database..."
mysql --defaults-extra-file="$work/my.cnf" --default-character-set=utf8mb4 "$MYSQL_DATABASE" < "$work/database.sql"

echo "[restore] Uploads..."
mkdir -p /data/storage/public
find /data/storage/public -mindepth 1 -delete
cp -a "$work/uploads/." /data/storage/public/
chown -R 33:33 /data/storage/public   # www-data in the app container

# Archives from before Recetas have no recetas/ folder: the current files are left as they are
if [ -d "$work/recetas" ]; then
    echo "[restore] Recetas files..."
    mkdir -p /data/storage/private/recetas
    find /data/storage/private/recetas -mindepth 1 -delete
    cp -a "$work/recetas/." /data/storage/private/recetas/
    chown -R 33:33 /data/storage/private
fi

echo "[restore] Done. Start the app: docker compose start app"
