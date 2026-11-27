#!/bin/sh
# Entry point of the cron container (ADR-003, ADR-015).
set -eu

# crond starts every job with an empty environment. Save the container environment
# (DATABASE_URL, APP_ENV, ...) so the jobs can load it. The file may contain secrets
# in production, so only root may read it.
export -p > /run/anvil-cron.env
chmod 600 /run/anvil-cron.env

# Install the crontab from the read-only mount with the owner and mode crond expects.
install -m 600 -o root -g root /etc/anvil/crontab /etc/crontabs/root

echo "anvil-cron: crontab installed, starting crond"

# Foreground, log to stderr (shown by "docker compose logs cron").
exec crond -f -d 8
