#!/bin/sh
# docker compose for production (ADR-019), for example:
#   sh docker/prod/compose.sh ps
#   sh docker/prod/compose.sh logs -f web
# ANVIL_ENV_FILE selects another settings file (used for local tests).
set -eu

cd "$(dirname "$0")/../.."
env_file="${ANVIL_ENV_FILE:-.env.prod.local}"
if [ ! -f "$env_file" ]; then
    echo "anvil: $env_file not found, run  sh docker/prod/setup.sh  first" >&2
    exit 1
fi
exec docker compose --env-file "$env_file" -f compose.prod.yaml "$@"
