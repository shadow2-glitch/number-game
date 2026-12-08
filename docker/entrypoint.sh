#!/bin/sh
set -eu

PORT=${PORT:-10000}

sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

cd /var/www/html

if [ -z "${APP_KEY:-}" ] || [ "${#APP_KEY}" -ne 51 ]; then
    echo "APP_KEY is missing or invalid; generating a temporary runtime APP_KEY for this container." >&2
    APP_KEY=$(php artisan key:generate --show)
    export APP_KEY
fi

attempt=1
until php artisan migrate --force; do
    if [ "$attempt" -ge 15 ]; then
        echo "Database migrations failed after ${attempt} attempts." >&2
        exit 1
    fi
    attempt=$((attempt + 1))
    echo "Waiting for the database..."
    sleep 2
done

php artisan config:cache

exec apache2-foreground
