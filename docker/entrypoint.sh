#!/bin/sh
set -e

cd /var/www/html

if [ ! -f .env ]; then
    cp .env.example .env
fi

chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

echo "Waiting for database..."
until php artisan migrate --force; do
    sleep 3
done

if [ "$1" = "apache2-foreground" ]; then
    cron
fi

exec "$@"
