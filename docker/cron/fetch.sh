#!/bin/sh
# Gets a backup back from the cloud storage and decrypts it (ADR-020). The private key
# is read from stdin and never stored:
#   ... exec -T cron sh /etc/anvil/fetch.sh anvil-<time> < private-key.txt
# Without a name it lists the backups in the cloud. Afterwards use restore.sh.
set -eu

# shellcheck source=docker/cron/storage.sh
. "$(dirname "$0")/storage.sh"

if ! storage_configured; then
    echo "anvil-fetch: no cloud storage configured" >&2
    exit 1
fi

if [ "$#" -eq 0 ]; then
    storage lsl "anvil:$BACKUP_S3_BUCKET" --include 'anvil-*.age'
    exit 0
fi

stamp="$1"
case "$stamp" in
    anvil-*[!A-Za-z0-9-]* | '') stamp="" ;;
    anvil-*) ;;
    *) stamp="" ;;
esac
if [ "$#" -ne 1 ] || [ -z "$stamp" ]; then
    echo "usage: fetch.sh [anvil-<time>] < private-key.txt" >&2
    exit 1
fi

umask 077
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT
key="$(cat)"

for name in "$stamp.dump" "$stamp.images.tar"; do
    storage copyto "anvil:$BACKUP_S3_BUCKET/$name.age" "$work/$name.age"
    printf '%s\n' "$key" | age --decrypt --identity - --output "$work/$name" "$work/$name.age"
done
# Only if both files are there and readable. Owner of the backup directory, original
# date (otherwise the retention period would start again), and marked as uploaded.
pg_restore --list "$work/$stamp.dump" > /dev/null
tar -tf "$work/$stamp.images.tar" > /dev/null
mkdir -p "$uploaded_dir"
for name in "$stamp.dump" "$stamp.images.tar"; do
    : > "$uploaded_dir/$name"
    cp "$work/$name" "$BACKUP_DIR/$name"
    touch -r "$work/$name.age" "$BACKUP_DIR/$name"
    chown "$(stat -c %u:%g "$BACKUP_DIR")" "$uploaded_dir" "$uploaded_dir/$name" "$BACKUP_DIR/$name"
done
echo "anvil-fetch: wrote $stamp.dump and $stamp.images.tar, restore with restore.sh"
