#!/bin/sh
set -e
cd /app

PORT="${PORT:-80}"

# Preview fallback: without an APP_KEY, sessions/encryption break on every
# restart. Generate an ephemeral one so a preview can boot; production
# MUST set a stable APP_KEY in Vercel environment variables.
if [ -z "$APP_KEY" ]; then
    echo "WARNING: APP_KEY not set — generating an ephemeral preview key." >&2
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    export APP_KEY
fi

# Preview mode: DB_CONNECTION=sqlite uses an ephemeral database in /tmp.
# Data resets whenever the container is replaced. Never use for real users,
# wallets or payments — production requires external MySQL 8.
if [ "$DB_CONNECTION" = "sqlite" ]; then
    DB_DATABASE="${DB_DATABASE:-/tmp/ask_astro.sqlite}"
    export DB_DATABASE
    mkdir -p "$(dirname "$DB_DATABASE")"
    touch "$DB_DATABASE"
    php artisan migrate --seed --force --no-interaction
elif [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

php artisan storage:link --force 2>/dev/null || true
php artisan config:clear --no-interaction || true
php artisan view:clear --no-interaction || true

exec frankenphp php-server --root public --listen ":$PORT"
