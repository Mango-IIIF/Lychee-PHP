#!/bin/sh
# Prepares Laravel's settings and the database on start, then runs Apache.
set -e

# Laravel reads its settings from .env: start from the example, with this container's URL and a
# database file in the storage volume, so the data survives rebuilds.
[ -f .env ] || cp .env.example .env
# On Vercel, without an APP_URL setting, use the project's production domain.
if [ -z "$APP_URL" ] && [ -n "$VERCEL_PROJECT_PRODUCTION_URL" ]; then
    APP_URL="https://${VERCEL_PROJECT_PRODUCTION_URL}"
fi
sed -i "s#^APP_URL=.*#APP_URL=${APP_URL}#" .env
grep -q '^DB_DATABASE=' .env || echo "DB_DATABASE=/var/www/html/storage/app/lychee.sqlite" >> .env
grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force

# Tables, users and one node per manifest, unless that has been done already.
php artisan site:install
chown -R www-data:www-data storage bootstrap/cache

exec apache2-foreground
