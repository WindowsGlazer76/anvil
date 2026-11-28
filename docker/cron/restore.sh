#!/bin/sh
# Restores a backup written by backup.sh (ADR-012, ADR-018). Overwrites the current data.
#   docker compose exec cron sh /etc/anvil/restore.sh var/backups/anvil-<time>.dump --yes
#
# The photos are restored from anvil-<time>.images.tar next to the dump, if it exists
# (older backups have none). They replace the whole photo directory.
#
# RESTORE_DATABASE_URL restores into another database instead of DATABASE_URL, for
# example to check a backup without touching the real data. The photos are then
# only checked, not restored.
set -eu

UPLOAD_DIR="${UPLOAD_DIR:-/var/www/html/var/uploads/requests}"
# The restore runs as root, but PHP-FPM must be able to read and write the photos.
UPLOAD_OWNER="${UPLOAD_OWNER:-www-data:www-data}"

usage() {
    echo "usage: restore.sh <backup file> --yes" >&2
    exit 1
}

[ "$#" -eq 2 ] || usage
[ "$2" = "--yes" ] || usage

file="$1"
# Relative paths are relative to the project, like the other commands.
case "$file" in
    /*) ;;
    *) file="/var/www/html/$file" ;;
esac
if [ ! -f "$file" ]; then
    echo "anvil-restore: $file not found" >&2
    exit 1
fi
images="${file%.dump}.images.tar"

target_url="${RESTORE_DATABASE_URL:-${DATABASE_URL:-}}"
if [ -z "$target_url" ]; then
    echo "anvil-restore: DATABASE_URL is not set" >&2
    exit 1
fi
# Same as in backup.sh: libpq does not know Doctrine's query parameters.
target_url="${target_url%%\?*}"

# Check the photo archive before anything is changed.
if [ -f "$images" ]; then
    tar -tf "$images" > /dev/null
fi

# All or nothing: a failed restore leaves the database as it was.
pg_restore --dbname="$target_url" --clean --if-exists --no-owner --no-privileges \
    --single-transaction --exit-on-error "$file"
echo "anvil-restore: restored database from $(basename "$file")"

if [ ! -f "$images" ]; then
    echo "anvil-restore: no photo archive next to the dump, photos left unchanged"
elif [ -n "${RESTORE_DATABASE_URL:-}" ]; then
    echo "anvil-restore: photo archive $(basename "$images") is readable (not restored in check mode)"
else
    # Unpack next to the target first, then swap, so a failure keeps the old photos.
    umask 077
    staging="$UPLOAD_DIR.restore"
    rm -rf "$staging" "$UPLOAD_DIR.old"
    mkdir -p "$staging"
    tar -xf "$images" -C "$staging"
    chown -R "$UPLOAD_OWNER" "$staging"
    if [ -d "$UPLOAD_DIR" ]; then
        mv "$UPLOAD_DIR" "$UPLOAD_DIR.old"
    fi
    mv "$staging" "$UPLOAD_DIR"
    rm -rf "$UPLOAD_DIR.old"
    echo "anvil-restore: restored photos from $(basename "$images")"
fi
