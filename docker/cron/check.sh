#!/bin/sh
# Health check of the cron container (ADR-020): unhealthy if there is no backup from
# the last 26 hours, or it did not reach the cloud storage.
set -eu

# shellcheck source=docker/cron/storage.sh
. "$(dirname "$0")/storage.sh"
max_age_minutes=1560

# A container that has just been started gets the same time for its first backup.
if [ -z "$(find /run/anvil-cron.env -mmin +"$max_age_minutes" 2> /dev/null)" ]; then
    exit 0
fi

newest="$(find "$BACKUP_DIR" -maxdepth 1 -name 'anvil-*.images.tar' -mmin -"$max_age_minutes" 2> /dev/null | sort | tail -n 1)"
if [ -z "$newest" ]; then
    echo "no backup in the last 26 hours"
    exit 1
fi
if storage_configured && [ ! -f "$uploaded_dir/$(basename "$newest")" ]; then
    echo "latest backup is not in the cloud storage"
    exit 1
fi
