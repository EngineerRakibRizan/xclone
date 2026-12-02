#!/bin/sh
# Pull the latest code, rebuild and restart. Data is kept.
#   sh /opt/sociel/deploy/docker/update.sh
set -e
cd "$(dirname "$0")"
git -C ../.. pull --ff-only
docker compose up -d --build
docker image prune -f >/dev/null
docker compose exec -T -u www-data api php artisan system:check
