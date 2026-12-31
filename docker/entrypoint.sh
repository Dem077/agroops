#!/bin/sh
set -eu
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
php artisan package:discover --no-interaction
php artisan migrate --force --no-interaction
php artisan warehouse:accounts --no-interaction
php artisan db:seed --class=StaffSeeder --force --no-interaction
php artisan db:seed --class=AdminStaffSeeder --force --no-interaction
php artisan warehouse:department-chat --no-interaction
php artisan config:cache --no-interaction
exec "$@"
