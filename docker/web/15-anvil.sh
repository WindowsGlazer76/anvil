#!/bin/sh
# Prepares the parts of the NGINX configuration that depend on the server (ADR-019).
# Runs at container start, and every 12 hours to pick up renewed certificates.
set -eu

dir=/etc/nginx/anvil
live="/etc/letsencrypt/live/${ANVIL_DOMAIN:?ANVIL_DOMAIN is not set}"
mkdir -p "$dir"

# --- Certificate: Let's Encrypt, until then self-signed so that NGINX can start ---
if [ -f "$live/fullchain.pem" ] && [ -f "$live/privkey.pem" ]; then
    ln -sf "$live/fullchain.pem" "$dir/fullchain.pem"
    ln -sf "$live/privkey.pem" "$dir/privkey.pem"
    # Only with a real certificate, otherwise a browser could lock itself out.
    echo 'add_header Strict-Transport-Security "max-age=2592000" always;' > "$dir/hsts.conf"
else
    if [ ! -f "$dir/fullchain.pem" ]; then
        echo "anvil-web: no certificate for $ANVIL_DOMAIN yet, using a self-signed one"
        openssl req -x509 -newkey rsa:2048 -nodes -days 365 -subj "/CN=$ANVIL_DOMAIN" \
            -keyout "$dir/privkey.pem" -out "$dir/fullchain.pem" 2> /dev/null
    fi
    : > "$dir/hsts.conf"
fi

# --- Site protection: on unless it is switched off explicitly ---
case "${ANVIL_SITE_PROTECTION:-on}" in
    off)
        : > "$dir/protection.conf"
        ;;
    on)
        if [ -z "${ANVIL_SITE_AUTH:-}" ]; then
            echo "anvil-web: ANVIL_SITE_PROTECTION is on, but ANVIL_SITE_AUTH is empty" >&2
            exit 1
        fi
        printf '%s\n' "$ANVIL_SITE_AUTH" > "$dir/htpasswd"
        chown root:nginx "$dir/htpasswd"
        chmod 640 "$dir/htpasswd"
        printf 'auth_basic "Anvil";\nauth_basic_user_file %s/htpasswd;\n' "$dir" > "$dir/protection.conf"
        ;;
    *)
        echo "anvil-web: ANVIL_SITE_PROTECTION must be on or off" >&2
        exit 1
        ;;
esac

# --- Optional IP addresses for /admin, separated by spaces ---
: > "$dir/admin.conf"
if [ -n "${ANVIL_ADMIN_IPS:-}" ]; then
    for ip in $ANVIL_ADMIN_IPS; do
        case "$ip" in
            *[!0-9a-fA-F.:/]*)
                echo "anvil-web: invalid address in ANVIL_ADMIN_IPS: $ip" >&2
                exit 1
                ;;
        esac
        echo "allow $ip;" >> "$dir/admin.conf"
    done
    echo "deny all;" >> "$dir/admin.conf"
fi

# Started by the NGINX entry point (not by the loop below): reload twice a day.
if [ "${1:-}" != "refresh" ]; then
    (
        while sleep 43200; do
            /docker-entrypoint.d/15-anvil.sh refresh && nginx -s reload
        done
    ) &
fi
