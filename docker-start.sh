#!/bin/sh
set -eu

if [ ! -f .env ]; then
    cp .env.example .env
fi

if [ "${APP_ENV:-local}" = "production" ]; then
    : "${APP_KEY:?APP_KEY belum tersedia}"
    : "${CAVE_OWNER_PASSWORD:?Password owner belum tersedia}"
    : "${CAVE_CASHIER_PASSWORD:?Password kasir belum tersedia}"
    : "${CAVE_WAREHOUSE_PASSWORD:?Password gudang belum tersedia}"
    : "${CAVE_CUSTOMER_PASSWORD:?Password customer belum tersedia}"
else
    if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=base64:' .env; then
        php artisan key:generate --force
    fi
fi

php artisan config:clear
php artisan migrate --force --seed
php artisan config:cache

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}" --no-reload
