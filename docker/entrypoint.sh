#!/bin/sh
set -e

[ -f .env ] || cp .env.example .env
[ -d vendor ] || composer install --no-interaction --prefer-dist

grep -q '^APP_KEY=base64' .env || php artisan key:generate --force

# wait for database, then migrate
until php artisan migrate --force; do
  echo "Waiting for database..."; sleep 2
done

exec "$@"
