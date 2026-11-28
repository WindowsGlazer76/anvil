#!/bin/sh
# Restores a backup written by backup.sh (ADR-012). Overwrites the current data.
#   docker compose exec cron sh /etc/anvil/restore.sh var/backups/anvil-<time>.dump --yes
#
# RESTORE_DATABASE_URL restores into another database instead of DATABASE_URL,
# for example to check a backup without touching the real data.
set -eu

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

target_url="${RESTORE_DATABASE_URL:-${DATABASE_URL:-}}"
if [ -z "$target_url" ]; then
    echo "anvil-restore: DATABASE_URL is not set" >&2
    exit 1
fi
# Same as in backup.sh: libpq does not know Doctrine's query parameters.
target_url="${target_url%%\?*}"

# All or nothing: a failed restore leaves the database as it was.
pg_restore --dbname="$target_url" --clean --if-exists --no-owner --no-privileges \
    --single-transaction --exit-on-error "$file"

echo "anvil-restore: restored $(basename "$file")"
