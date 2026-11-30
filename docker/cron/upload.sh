#!/bin/sh
# Encrypts the local backups and uploads them to the cloud storage (ADR-020).
# Called by backup.sh. Uploads everything that is not there yet, so a failed night is
# made up for the next time.
#
# Encryption with age and a public key only: whoever takes over this server cannot
# read the backups in the cloud. Old ones are deleted by a lifecycle rule of the
# bucket, so the access key needs no permission to delete (docs/rules/deployment.md).
set -eu

# shellcheck source=docker/cron/storage.sh
. "$(dirname "$0")/storage.sh"

if ! storage_configured; then
    echo "anvil-backup: no cloud storage configured, backups stay on this server only"
    exit 0
fi

umask 077
mkdir -p "$uploaded_dir"
encrypted="$BACKUP_DIR/.upload.age"
trap 'rm -f "$encrypted"' EXIT

for file in "$BACKUP_DIR"/anvil-*.dump "$BACKUP_DIR"/anvil-*.images.tar; do
    [ -f "$file" ] || continue
    name="$(basename "$file")"
    if [ -f "$uploaded_dir/$name" ]; then
        continue
    fi
    age --recipient "$BACKUP_AGE_RECIPIENT" --output "$encrypted" "$file"
    storage copyto "$encrypted" "anvil:$BACKUP_S3_BUCKET/$name.age"
    : > "$uploaded_dir/$name"
    echo "anvil-backup: uploaded $name.age ($(wc -c < "$encrypted") bytes)"
done

# Forget files that the retention period has removed.
for marker in "$uploaded_dir"/anvil-*; do
    [ -f "$marker" ] || continue
    if [ ! -f "$BACKUP_DIR/$(basename "$marker")" ]; then
        rm -f "$marker"
    fi
done
