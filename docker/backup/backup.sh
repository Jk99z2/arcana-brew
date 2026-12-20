#!/bin/sh
# Creates /backups/arcana-<YYYY-MM-DD_HHMM>[-label].tar.gz with:
#   database.sql  full MySQL dump (menu, settings, history, admin users)
#   uploads/      storage/app/public (photos, logo, favicon)
#   recetas/      storage/app/private/recetas (files attached to Recetas, admin only)
#   info.txt      when, what, app version
# Then deletes archives older than BACKUP_KEEP_DAYS.
#
# Usage (from the project folder):
#   docker compose exec backup sh /scripts/backup.sh [label]
set -eu

label=${1:+-$1}
stamp=$(date +%Y-%m-%d_%H%M%S)
name="arcana-$stamp$label.tar.gz"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

# Password via an options file, not argv (visible in ps)
umask 077
printf '[client]\nhost=db\nuser=%s\npassword=%s\n' "$MYSQL_USER" "$MYSQL_PASSWORD" > "$work/my.cnf"
umask 022

echo "[backup] $(date '+%F %T %Z') starting $name"

# --single-transaction: consistent snapshot without locking InnoDB tables
mysqldump --defaults-extra-file="$work/my.cnf" --single-transaction --no-tablespaces \
    --routines --triggers --default-character-set=utf8mb4 "$MYSQL_DATABASE" > "$work/database.sql"

mkdir -p "$work/uploads" "$work/recetas"
if [ -d /data/storage/public ]; then
    cp -a /data/storage/public/. "$work/uploads/"
fi
if [ -d /data/storage/private/recetas ]; then
    cp -a /data/storage/private/recetas/. "$work/recetas/"
fi

{
    echo "created:   $(date '+%F %T %Z')"
    echo "database:  $MYSQL_DATABASE ($(wc -c < "$work/database.sql") bytes)"
    echo "uploads:   $(find "$work/uploads" -type f ! -name .gitignore | wc -l) files"
    echo "recetas:   $(find "$work/recetas" -type f | wc -l) files"
} > "$work/info.txt"
rm "$work/my.cnf"

# Write under a temporary name and rename, so a half-written archive never looks valid
tar czf "/backups/.$name.part" -C "$work" database.sql uploads recetas info.txt
mv "/backups/.$name.part" "/backups/$name"
chown "${BACKUP_UID:-1000}:${BACKUP_GID:-1000}" "/backups/$name"

echo "[backup] done: $name ($(du -h "/backups/$name" | cut -f1))"

# Retention: only after a successful backup, so failures never eat the old ones
keep=${BACKUP_KEEP_DAYS:-14}
find /backups -maxdepth 1 -name 'arcana-*.tar.gz' -mtime "+$keep" -print -delete | sed 's/^/[backup] removed old: /'
find /backups -maxdepth 1 -name '.arcana-*.part' -mmin +60 -delete
