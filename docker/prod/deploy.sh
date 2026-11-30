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
    compose exec -T cron sh /etc/anvil/run-job.sh sh /etc/anvil/backup.sh
fi

echo "anvil-deploy: migrating"
compose up -d --wait db
compose run --rm --no-deps -T php php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "anvil-deploy: starting"
# --wait also waits for the health check of web, which loads a page through PHP.
if ! compose up -d --remove-orphans --wait --wait-timeout 180 \
    || ! compose exec -T php php bin/console dbal:run-sql -q 'SELECT 1'; then
    echo "anvil-deploy: the application does not answer, see  sh docker/prod/compose.sh logs" >&2
    exit 1
fi
echo "anvil-deploy: done"
