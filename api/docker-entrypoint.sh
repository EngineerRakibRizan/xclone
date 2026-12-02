#!/bin/sh
set -e

# Only the API container prepares the database; the queue worker and the
# scheduler start from the same image and skip this.
if [ "$1" = "php-fpm" ]; then
  php artisan migrate --force
  php artisan db:seed --class=InterestSeeder --force
  php artisan config:cache
  php artisan route:cache
  chown -R www-data:www-data storage bootstrap/cache
fi

exec "$@"
