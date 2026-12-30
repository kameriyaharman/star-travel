#!/bin/sh
set -e
# The volume at storage/app starts empty.
mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
php artisan optimize
# The database can need a few seconds after a fresh deploy.
n=0
until php artisan migrate --force; do n=$((n + 1)); [ "$n" -ge 15 ] && exit 1; echo "Waiting for the database"; sleep 4; done
php artisan db:seed --force
php artisan schedule:work &
exec frankenphp php-server --root public --listen ":${PORT:-8080}"
