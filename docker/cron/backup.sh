#!/bin/sh
# Daily database backup (ADR-012, Changes §11). Run by crond, or by hand:
#   docker compose exec cron sh /etc/anvil/backup.sh
#
# Writes a compressed pg_dump (custom format, restore with restore.sh), checks that
# it can be read, then deletes backups older than the retention period.
set -eu

BACKUP_DIR="${BACKUP_DIR:-/var/www/html/var/backups}"
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-7}"

if [ -z "${DATABASE_URL:-}" ]; then
    echo "anvil-backup: DATABASE_URL is not set" >&2
    exit 1
fi
case "$BACKUP_RETENTION_DAYS" in
    '' | *[!0-9]* | 0)
        echo "anvil-backup: BACKUP_RETENTION_DAYS must be a positive whole number" >&2
        exit 1
        ;;
esac

# libpq understands postgresql:// URLs, but not Doctrine's query parameters
# (serverVersion, charset), so they are cut off.
db_url="${DATABASE_URL%%\?*}"

# Backups contain personal data: only the owner may read them.
umask 077
mkdir -p "$BACKUP_DIR"

name="anvil-$(date -u +%Y%m%dT%H%M%SZ).dump"
target="$BACKUP_DIR/$name"
partial="$target.partial"
trap 'rm -f "$partial"' EXIT

pg_dump --dbname="$db_url" --format=custom --compress=9 --no-owner --no-privileges --file="$partial"

# A dump that pg_restore cannot list is useless; fail loudly instead of keeping it.
pg_restore --list "$partial" > /dev/null

# Only complete, readable dumps get the final name.
mv "$partial" "$target"
echo "anvil-backup: wrote $name ($(wc -c < "$target") bytes)"

# Deleted data must not live on in old backups for longer than the retention period.
# -mtime +N matches files at least N+1 full days old, so N = days - 1 keeps
# exactly one backup per day for the retention period.
find "$BACKUP_DIR" -maxdepth 1 -type f -name 'anvil-*.dump' -mtime +"$((BACKUP_RETENTION_DAYS - 1))" \
    -print -exec rm -f {} + | sed 's/^/anvil-backup: deleted /'
