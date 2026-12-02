#!/bin/sh
# Save the database and uploaded images to deploy/docker/backups/.
# Run nightly from cron:  15 3 * * * sh /opt/sociel/deploy/docker/backup.sh
# Keep a copy of .env (it holds APP_KEY) somewhere safe as well; without it
# the provider keys saved from the dashboard cannot be read.
set -e
cd "$(dirname "$0")"
mkdir -p backups
stamp=$(date +%Y%m%d-%H%M)

docker compose exec -T db pg_dump -U sociel -d sociel | gzip > "backups/db-$stamp.sql.gz"
docker run --rm -v sociel_media:/media:ro -v "$(pwd)/backups:/out" alpine:3 tar czf "/out/media-$stamp.tar.gz" -C /media .

# Keep two weeks.
find backups -type f -mtime +14 -delete
echo "Saved backups/db-$stamp.sql.gz and backups/media-$stamp.tar.gz"
