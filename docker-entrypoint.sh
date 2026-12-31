#!/bin/sh
set -eu

# Dynamically bind Apache to ${PORT} (Render, Railway, Fly.io) defaulting to 80
PORT="${PORT:-80}"
case "$PORT" in
    ''|*[!0-9]*)
        PORT=80
        ;;
esac

if [ -f /etc/apache2/ports.conf ]; then
    sed -ri "s/^Listen[[:space:]]+[0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
fi

if [ -f /etc/apache2/sites-available/000-default.conf ]; then
    sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
fi

# Map managed MySQL plugin env vars (e.g. Railway MYSQL*) into DB_* when DB_* is unset.
# Never fail startup when values are empty so the web installer or healthcheck can still boot.
if [ -z "${DB_HOST:-}" ] && [ -n "${MYSQLHOST:-}" ]; then
    export DB_HOST="$MYSQLHOST"
fi
if [ -z "${DB_PORT:-}" ] && [ -n "${MYSQLPORT:-}" ]; then
    export DB_PORT="$MYSQLPORT"
fi
if [ -z "${DB_NAME:-}" ] && [ -n "${MYSQLDATABASE:-}" ]; then
    export DB_NAME="$MYSQLDATABASE"
fi
if [ -z "${DB_USER:-}" ] && [ -n "${MYSQLUSER:-}" ]; then
    export DB_USER="$MYSQLUSER"
fi
if [ -z "${DB_PASS:-}" ] && [ -n "${MYSQLPASSWORD:-}" ]; then
    export DB_PASS="$MYSQLPASSWORD"
fi

# Optional idempotent schema migration on container boot when explicitly enabled
if [ "${AUTO_MIGRATE:-false}" = "true" ] && [ -n "${DB_HOST:-}" ] && [ -n "${DB_NAME:-}" ] && [ -n "${DB_USER:-}" ]; then
    php /var/www/html/database/migrate.php || echo "[RateDrift] Auto-migrate skipped (database not ready yet)." >&2
fi

exec "$@"
