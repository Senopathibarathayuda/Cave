#!/bin/sh
set -eu
if [ ! -f .env ]; then cp .env.example .env; fi
if ! grep -q '^APP_KEY=base64:' .env; then php artisan key:generate --force; fi
php artisan config:clear
php artisan migrate --force --seed
php artisan config:cache
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
