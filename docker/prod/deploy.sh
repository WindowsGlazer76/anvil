#!/bin/sh
# Installs or updates Anvil on the server (ADR-019): build, back up, migrate, restart.
#   sh docker/prod/deploy.sh
# The previous images are kept as anvil-app:previous and anvil-web:previous.
set -eu

cd "$(dirname "$0")/../.."
compose() { sh docker/prod/compose.sh "$@"; }

for image in anvil-app anvil-web; do
    if docker image inspect "$image:latest" > /dev/null 2>&1; then
        docker tag "$image:latest" "$image:previous"
    fi
done

echo "anvil-deploy: building"
compose build --pull web php

# Migrations change the data, so back up first (not on the very first start).
if [ -n "$(compose ps --status running -q cron)" ]; then
    echo "anvil-deploy: backing up"
    # A problem with the cloud storage must not block an update.
    compose exec -T -e BACKUP_UPLOAD=off cron sh /etc/anvil/run-job.sh sh /etc/anvil/backup.sh
fi

echo "anvil-deploy: migrating"
compose up -d --wait db
compose run --rm --no-deps -T php php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "anvil-deploy: starting"
# --wait also waits for the health check of web, which loads a page through PHP.
compose up -d --remove-orphans
if ! compose up -d --wait --wait-timeout 180 web \
    || ! compose exec -T php php bin/console dbal:run-sql -q 'SELECT 1'; then
    echo "anvil-deploy: the application does not answer, see  sh docker/prod/compose.sh logs" >&2
    exit 1
fi
compose exec -T cron sh /etc/anvil/run-job.sh sh /etc/anvil/upload.sh \
    || echo "anvil-deploy: WARNING, the backup did not reach the cloud storage" >&2
echo "anvil-deploy: done"
