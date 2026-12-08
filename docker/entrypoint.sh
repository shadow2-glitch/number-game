#!/bin/sh
set -eu

PORT=${PORT:-10000}

sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

cd /var/www/html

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
