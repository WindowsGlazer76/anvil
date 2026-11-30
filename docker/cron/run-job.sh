#!/bin/sh
# Runs one scheduled job: loads the container environment (crond starts jobs without
# it) and switches to JOB_USER. In production that is www-data, the user of PHP-FPM,
# so files in var/ belong to the same user (ADR-015). Locally jobs run as root.
set -eu

# shellcheck disable=SC1091 # written by entrypoint.sh
. /run/anvil-cron.env
cd /var/www/html

if [ "${JOB_USER:-root}" = "root" ]; then
    exec "$@"
fi
HOME=/tmp exec su-exec "$JOB_USER" "$@"
