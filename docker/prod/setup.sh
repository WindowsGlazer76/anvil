#!/bin/sh
# Creates .env.prod.local with the settings and secrets of this server (ADR-019).
# Run once on the server; asks for the domain and the two logins. Passwords are only
# stored as hashes. An existing file is never overwritten.
set -eu

cd "$(dirname "$0")/../.."
env_file="${ANVIL_ENV_FILE:-.env.prod.local}"
if [ -e "$env_file" ]; then
    echo "anvil-setup: $env_file already exists, nothing changed" >&2
    exit 1
fi

ask() { # ask <question>
    printf '%s: ' "$1" >&2
    IFS= read -r answer
    printf '%s' "$answer"
}

ask_secret() { # ask_secret <question>: no echo on a terminal
    printf '%s: ' "$1" >&2
    if [ -t 0 ]; then
        stty -echo
        trap 'stty echo' EXIT INT TERM
    fi
    IFS= read -r answer
    if [ -t 0 ]; then
        stty echo
        trap - EXIT INT TERM
        printf '\n' >&2
    fi
    printf '%s' "$answer"
}

hash_password() { # hash_password <cost>, password on stdin
    docker run --rm -i php:8.4-cli-alpine php -r \
        'echo password_hash(stream_get_contents(STDIN), PASSWORD_BCRYPT, ["cost" => (int) $argv[1]]);' -- "$1"
}

check_name() { # letters, digits, dot, underscore, hyphen
    case "$1" in
        '' | *[!A-Za-z0-9._-]*)
            echo "anvil-setup: only letters, digits, dot, underscore and hyphen are allowed" >&2
            exit 1
            ;;
    esac
}

check_password() {
    if [ "${#1}" -lt 12 ]; then
        echo "anvil-setup: passwords need at least 12 characters" >&2
        exit 1
    fi
}

domain="$(ask 'Domain, e.g. anvil.example.com')"
check_name "$domain"
admin_user="$(ask 'Login for /admin: user name')"
check_name "$admin_user"
admin_password="$(ask_secret 'Login for /admin: password (at least 12 characters)')"
check_password "$admin_password"
site_user="$(ask 'Site protection: user name')"
check_name "$site_user"
site_password="$(ask_secret 'Site protection: password (at least 12 characters)')"
check_password "$site_password"

echo "anvil-setup: hashing the passwords ..." >&2
admin_hash="$(printf '%s' "$admin_password" | hash_password 13)"
# Checked on every request, so a lower cost than for the admin login.
site_hash="$(printf '%s' "$site_password" | hash_password 9)"
app_secret="$(openssl rand -hex 32)"
db_password="$(openssl rand -hex 32)"

umask 077
cat > "$env_file" <<EOF
# Anvil production settings, created by docker/prod/setup.sh. Contains secrets:
# never commit, keep a copy in a password manager.
ANVIL_DOMAIN='$domain'

# Password in front of the whole site: on or off.
ANVIL_SITE_PROTECTION='on'
ANVIL_SITE_AUTH='$site_user:$site_hash'

# Optional: only these IP addresses may open /admin, separated by spaces.
ANVIL_ADMIN_IPS=''

APP_SECRET='$app_secret'
# Only used when the database is created for the first time.
POSTGRES_PASSWORD='$db_password'
ADMIN_USERNAME='$admin_user'
ADMIN_PASSWORD_HASH='$admin_hash'

# Cloud storage for backups, all empty = local only (docs/rules/deployment.md).
BACKUP_S3_ENDPOINT=''
BACKUP_S3_REGION=''
BACKUP_S3_BUCKET=''
BACKUP_S3_ACCESS_KEY_ID=''
BACKUP_S3_SECRET_ACCESS_KEY=''
# Public key only (age1...); the private key must never be on this server.
BACKUP_AGE_RECIPIENT=''
# Optional: address of a monitor that expects a call after every backup.
BACKUP_HEARTBEAT_URL=''
EOF
echo "anvil-setup: wrote $env_file" >&2
