#!/bin/sh
# Runs backup.sh every day at BACKUP_TIME (HH:MM, in TZ). Keeps running if one backup fails.
set -u

time=${BACKUP_TIME:-03:00}
echo "[scheduler] daily backups at $time ($TZ), keeping ${BACKUP_KEEP_DAYS:-14} days in /backups"

while true; do
    now=$(date +%s)
    next=$(date -d "today $time" +%s)
    [ "$next" -le "$now" ] && next=$(date -d "tomorrow $time" +%s)
    echo "[scheduler] next backup: $(date -d "@$next" '+%F %T %Z')"
    sleep $((next - now))

    sh /scripts/backup.sh || echo "[scheduler] BACKUP FAILED at $(date '+%F %T %Z')" >&2
done
