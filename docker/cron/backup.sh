#!/bin/sh
# Daily backup of the database and the request photos (ADR-012, ADR-018, Changes §11).
# Run by crond, or by hand:
#   docker compose exec cron sh /etc/anvil/backup.sh
#
# Writes two files with the same time stamp:
#   anvil-<time>.dump         compressed pg_dump (custom format)
#   anvil-<time>.images.tar   the photo directory (photos are already compressed)
# Both are checked before they get their final name. Restore with restore.sh.
# Afterwards backups older than the retention period are deleted.
set -eu

BACKUP_DIR="${BACKUP_DIR:-/var/www/html/var/backups}"
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-7}"
UPLOAD_DIR="${UPLOAD_DIR:-/var/www/html/var/uploads/requests}"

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
# The photo directory is created by PHP-FPM (www-data) on the first upload. Creating it
# here as root would lock the web server out, so an empty archive is written instead.
if [ ! -d "$UPLOAD_DIR" ]; then
    UPLOAD_DIR="$(mktemp -d)"
fi

stamp="anvil-$(date -u +%Y%m%dT%H%M%SZ)"
dump="$BACKUP_DIR/$stamp.dump"
images="$BACKUP_DIR/$stamp.images.tar"
trap 'rm -f "$dump.partial" "$images.partial"' EXIT

# Database first, then the photos: a photo saved in between has no record in the
# dump yet and is simply one file too many after a restore (the nightly cleanup
# removes such files).
pg_dump --dbname="$db_url" --format=custom --compress=9 --no-owner --no-privileges --file="$dump.partial"
tar -cf "$images.partial" -C "$UPLOAD_DIR" .

# An unreadable backup is useless; fail loudly instead of keeping it.
pg_restore --list "$dump.partial" > /dev/null
tar -tf "$images.partial" > /dev/null

# Only complete, readable backups get their final names.
mv "$dump.partial" "$dump"
mv "$images.partial" "$images"
echo "anvil-backup: wrote $stamp.dump ($(wc -c < "$dump") bytes) and $stamp.images.tar ($(wc -c < "$images") bytes)"

# Deleted data must not live on in old backups for longer than the retention period.
# -mtime +N matches files at least N+1 full days old, so N = days - 1 keeps
# exactly one backup per day for the retention period.
find "$BACKUP_DIR" -maxdepth 1 -type f \( -name 'anvil-*.dump' -o -name 'anvil-*.images.tar' \) \
    -mtime +"$((BACKUP_RETENTION_DAYS - 1))" -print -exec rm -f {} + | sed 's/^/anvil-backup: deleted /'

# Off the server (ADR-020). A failed upload keeps the local backup, is reported as an
# error and is made up for with the next backup. deploy.sh skips it.
if [ "${BACKUP_UPLOAD:-on}" = "on" ]; then
    sh "$(dirname "$0")/upload.sh"
    # Tells an external monitor that everything worked; it raises the alarm if the
    # call stays away. A monitor that cannot be reached is no failed backup.
    if [ -n "${BACKUP_HEARTBEAT_URL:-}" ]; then
        wget -q -T 20 -O /dev/null "$BACKUP_HEARTBEAT_URL" \
            || echo "anvil-backup: heartbeat could not be sent" >&2
    fi
fi
