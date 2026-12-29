#!/bin/sh
set -e

cd /app || exit

# Prepare persistent storage
mkdir -p /app/storage/database
mkdir -p /app/storage/app/public /app/storage/logs
touch /app/storage/database/database.sqlite
touch /app/storage/feeds.txt
mkdir -p /app/storage/framework/cache
mkdir -p /app/storage/framework/sessions
mkdir -p /app/storage/framework/testing
mkdir -p /app/storage/framework/views

# Generate a unique encryption key for this installation
if [ -z "${APP_KEY:-}" ]; then
    KEY_FILE=/app/storage/app/.rssplus-app-key

    if [ ! -s "$KEY_FILE" ]; then
        (
            umask 077
            TEMP_KEY=$(mktemp "${KEY_FILE}.XXXXXX")
            trap 'rm -f "$TEMP_KEY"' EXIT
            php85 -r 'echo "base64:" . base64_encode(random_bytes(32)) . PHP_EOL;' > "$TEMP_KEY"
            mv "$TEMP_KEY" "$KEY_FILE"
        )
    fi

    chmod 600 "$KEY_FILE"
    APP_KEY=$(cat "$KEY_FILE")
fi

export APP_KEY

# A restarted container may still have the previous environment cached.
php85 artisan config:clear
if [ -e public/storage ] || [ -L public/storage ]; then
    echo 'Unsafe public/storage mapping. Remove it before starting RSS+.' >&2
    exit 1
fi
php85 artisan migrate --force
php85 artisan config:cache
php85 artisan view:cache

# Set permissions only on writable directories
chown -R www /app/storage /app/bootstrap/cache

exec supervisord -c /app/docker/services.conf
