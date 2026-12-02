#!/bin/sh
# Pull the latest code and restart. Run from anywhere: sh /var/www/sociel/deploy/update.sh
set -e
cd /var/www/sociel
git pull --ff-only

cd api
composer install --no-dev --optimize-autoloader --no-interaction
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo supervisorctl restart 'sociel-queue:*'

cd ../web
pnpm install --frozen-lockfile
pnpm build
pm2 restart sociel-web
