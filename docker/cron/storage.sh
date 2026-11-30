# shellcheck shell=sh
# Settings of the cloud storage for backups (ADR-020), sourced by upload.sh, fetch.sh
# and check.sh. Any S3-compatible provider; nothing is configured by default.

BACKUP_DIR="${BACKUP_DIR:-/var/www/html/var/backups}"
# One empty file per uploaded backup file.
# shellcheck disable=SC2034 # used by the scripts that source this file
uploaded_dir="$BACKUP_DIR/.uploaded"

# True if cloud storage is wanted. Half a configuration is an error, never "off".
storage_configured() {
    if [ -z "${BACKUP_S3_ENDPOINT:-}${BACKUP_S3_BUCKET:-}${BACKUP_S3_ACCESS_KEY_ID:-}${BACKUP_S3_SECRET_ACCESS_KEY:-}${BACKUP_AGE_RECIPIENT:-}" ]; then
        return 1
    fi
    for name in BACKUP_S3_ENDPOINT BACKUP_S3_BUCKET BACKUP_S3_ACCESS_KEY_ID BACKUP_S3_SECRET_ACCESS_KEY BACKUP_AGE_RECIPIENT; do
        eval "value=\${$name:-}"
        if [ -z "$value" ]; then
            echo "anvil-backup: cloud storage is only partly configured, $name is missing" >&2
            exit 1
        fi
    done
    return 0
}

# rclone without a configuration file: credentials only in the environment.
storage() {
    RCLONE_CONFIG=/dev/null \
        RCLONE_CONFIG_ANVIL_TYPE=s3 \
        RCLONE_CONFIG_ANVIL_PROVIDER=Other \
        RCLONE_CONFIG_ANVIL_ENDPOINT="$BACKUP_S3_ENDPOINT" \
        RCLONE_CONFIG_ANVIL_REGION="${BACKUP_S3_REGION:-}" \
        RCLONE_CONFIG_ANVIL_ACCESS_KEY_ID="$BACKUP_S3_ACCESS_KEY_ID" \
        RCLONE_CONFIG_ANVIL_SECRET_ACCESS_KEY="$BACKUP_S3_SECRET_ACCESS_KEY" \
        RCLONE_CONFIG_ANVIL_NO_CHECK_BUCKET=true \
        rclone --retries 3 --low-level-retries 3 --contimeout 20s --timeout 5m "$@"
}
