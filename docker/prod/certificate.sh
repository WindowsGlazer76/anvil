#!/bin/sh
# Requests the first Let's Encrypt certificate (ADR-019). The domain must already point
# to this server and port 80 must be open. certbot asks for the e-mail address and the
# terms of service. Renewals are automatic afterwards.
#   sh docker/prod/certificate.sh            real certificate
#   sh docker/prod/certificate.sh --dry-run  test without using up the rate limit
set -eu

cd "$(dirname "$0")/../.."
compose() { sh docker/prod/compose.sh "$@"; }

domain="$(compose exec -T web printenv ANVIL_DOMAIN)"
compose run --rm --entrypoint certbot certbot certonly \
    --webroot --webroot-path /var/www/acme --domain "$domain" "$@"

compose exec -T web /docker-entrypoint.d/15-anvil.sh refresh
compose exec -T web nginx -s reload
echo "anvil-certificate: NGINX uses the current certificate"
